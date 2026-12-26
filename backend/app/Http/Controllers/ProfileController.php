<?php

namespace App\Http\Controllers;

use App\Models\Klients;
use App\Models\Persona;
use App\Rules\PasswordBytes;
use App\Support\EmailVerification;
use App\Support\AccountRestrictions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;

class ProfileController extends Controller
{
    public function show(Request $request, string $personaId): JsonResponse
    {
        $this->authorizeProfile($request, $personaId);

        return response()->json(['persona' => $request->user()->profileData()])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, string $personaId, EmailVerification $verification): JsonResponse
    {
        $this->authorizeProfile($request, $personaId);

        try {
            $persona = DB::transaction(function () use ($request, $personaId) {
                $persona = Persona::whereKey($personaId)->lockForUpdate()->firstOrFail();
                AccountRestrictions::assertCurrent($request->user(), $persona);
                AccountRestrictions::assertUnblocked($persona);
                if ($request->exists('loma')) {
                    throw ValidationException::withMessages(['loma' => __('app.profileRoleFixed')]);
                }
                if ($request->exists('email') || ($request->exists('epasts') && $persona->epasts !== null)) {
                    throw ValidationException::withMessages(['epasts' => __('app.profileEmailFixed')]);
                }
                if ($request->filled('password') && $persona->parole === null) {
                    abort_unless($request->user()->currentAccessToken() instanceof TransientToken
                        && $request->hasSession() && $request->user('web')?->is($persona), 403, __('app.authenticationRequired'));
                }

                $persona = $this->saveProfile($request->all(), $persona);
                if (! $persona->hasVerifiedEmail()) {
                    $persona->tokens()->delete();
                    $persona->purgeDatabaseSessions();
                } elseif ($persona->wasChanged('parole')) {
                    $token = $request->user()->currentAccessToken();
                    $persona->tokens()->when($token instanceof PersonalAccessToken,
                        fn ($tokens) => $tokens->whereKeyNot($token->getKey()))->delete();
                }

                return $persona;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($request->filled('epasts') && Persona::forEmail($request->string('epasts')->value())->exists()) {
                throw ValidationException::withMessages(['epasts' => __('app.emailTaken')]);
            }
            if ($request->filled('lietotajvards') && Klients::where('lietotajvards', $request->input('lietotajvards'))->exists()) {
                throw ValidationException::withMessages(['lietotajvards' => __('app.usernameTaken')]);
            }
            throw $exception;
        }

        // Keep Sanctum's authenticated session user in sync when the password changes.
        $request->user()->setRawAttributes($persona->getAttributes(), true);
        if ($persona->wasChanged('parole') && $request->hasSession() && $request->user('web')?->is($persona)) {
            $request->session()->put('account_session_generation', (int) $persona->session_generation);
        }

        if (! $persona->hasVerifiedEmail()) {
            $verification->clearWebSessionFor($request, $persona->getKey());

            $requestId = (string) Str::uuid();

            return response()->json($verification->requestFor($request, $persona, $requestId))
                ->header('Cache-Control', 'no-store')->header('X-Request-ID', $requestId);
        }

        return response()->json([
            'persona' => $persona->profileData(),
            'message' => __('app.profileUpdated'),
        ])->header('Cache-Control', 'no-store');
    }

    private function saveProfile(array $input, Persona $persona): Persona
    {
        $onboarding = ! $persona->profile_completed;
        $google = $persona->google_id !== null;
        $relation = match ($persona->loma) {
            'klients' => $persona->klients(),
            'pakalpojumu_sniedzejs' => $persona->pakalpojumuSniedzejs(),
            default => null,
        };
        $roleProfile = $relation?->first();
        $rules = [
            'vards' => $google ? ['string', 'max:50'] : ['string', 'min:2', 'max:50'],
            'uzvards' => ['nullable', 'string', 'max:50'],
            'kontakttalrunis' => ['string', 'min:6', 'max:20'],
            'password' => ['string', new PasswordBytes, Password::defaults()],
        ];

        if ($google) {
            $rules['kontakttalrunis'][] = 'regex:/^\+?[0-9 \-()]+$/D';
        } else {
            $rules['kontakttalrunis'][] = 'nullable';
        }

        if ($persona->epasts === null && $onboarding) {
            if (isset($input['epasts']) && is_string($input['epasts'])) {
                $input['epasts'] = Persona::normalizeEmail($input['epasts']);
            }
            $rules['epasts'] = ['email', 'max:255', function (string $field, mixed $value, \Closure $fail) {
                if (is_string($value) && Persona::forEmail($value)->exists()) {
                    $fail(__('app.emailTaken'));
                }
            }];
        }

        if ($persona->loma === 'klients') {
            $rules['lietotajvards'] = [
                'string', 'max:30',
                Rule::unique('klients', 'lietotajvards')->ignore($roleProfile?->getKey(), 'klients_id'),
            ];
            if ($google) {
                $rules['lietotajvards'][] = 'min:3';
            }
        } elseif ($persona->loma === 'pakalpojumu_sniedzejs') {
            $rules += [
                'registracijas_numurs' => ['string', 'max:20'],
                'iela' => ['string', 'max:150'],
                'majas_numurs' => ['string', 'max:20'],
                'dzivokla_numurs' => ['nullable', 'string', 'max:20'],
                'pilseta' => ['string', 'max:100'],
                'pasta_indekss' => ['string', 'max:20'],
                'latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            ];
        }

        $required = $persona->requiredProfileFields();
        if ($onboarding) {
            $input += Arr::only($persona->getAttributes() + ($roleProfile?->getAttributes() ?? []), $required);
        }
        foreach ($rules as $field => &$fieldRules) {
            if ($onboarding && in_array($field, $required, true)) {
                array_unshift($fieldRules, 'bail', 'required');
            } elseif ($google && in_array($field, $required, true)) {
                array_unshift($fieldRules, 'sometimes', 'bail', 'required');
            } else {
                array_unshift($fieldRules, 'sometimes', 'bail');
            }
        }
        unset($fieldRules);

        if (array_key_exists('password', $input) && $persona->parole !== null) {
            $rules['current_password'] = ['bail', 'required', 'string', 'max:1024', function (string $field, #[\SensitiveParameter] string $value, \Closure $fail) use ($persona) {
                if (! Hash::check($value, $persona->parole)) {
                    $fail(__('validation.current_password'));
                }
            }];
        }

        $data = Validator::make($input, $rules, [
            'lietotajvards.unique' => __('app.usernameTaken'),
            'kontakttalrunis.regex' => __('app.invalidPhone'),
            'current_password.required' => __('app.passwordRequired'),
            'current_password.string' => __('app.passwordInvalid'),
            'current_password.max' => __('app.passwordInvalid'),
        ])->validate();

        $personalFields = ['vards', 'uzvards', 'epasts', 'kontakttalrunis', 'password', 'current_password'];
        $persona->fill(array_filter(Arr::only($data, $personalFields), fn ($value) => $value !== null));
        if ($persona->isDirty('epasts')) {
            $persona->email_verified_at = null;
        }
        if (isset($data['password'])) {
            $persona->parole = Hash::make($data['password']);
            $persona->session_generation++;
        }

        $roleFields = Arr::except($data, $personalFields);
        if ($roleProfile) {
            $roleProfile->update($roleFields);
        } elseif ($onboarding) {
            $relation->create($roleFields);
        }
        if ($onboarding) {
            $persona->profile_completed = true;
        }
        $persona->save();

        return $persona;
    }

    private function authorizeProfile(Request $request, string $personaId): void
    {
        abort_unless((string) $request->user()->getKey() === ltrim($personaId, '0'), 403, __('app.profileForbidden'));
    }
}
