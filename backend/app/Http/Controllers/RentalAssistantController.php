<?php

namespace App\Http\Controllers;

use App\Models\TransportliedzieklsVeids;
use App\Support\RentalAssistantCriteria;
use App\Support\RentalAssistantModel;
use App\Support\RentalAssistantSearch;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RentalAssistantController extends Controller
{
    public function status(): JsonResponse
    {
        return response()->json(['enabled' => RentalAssistantModel::enabled()])
            ->header('Cache-Control', 'no-store');
    }

    public function __invoke(Request $request, RentalAssistantModel $model, RentalAssistantSearch $search): JsonResponse
    {
        if (! RentalAssistantModel::enabled()) {
            return response()->json(['code' => 'disabled'], 503);
        }

        if (! $request->isJson() || strlen($request->getContent()) > 8192) {
            return response()->json(['code' => 'invalid_message'], 422);
        }

        $data = validator($request->json()->all(), [
            'action' => ['required', Rule::in(['message', 'search'])],
            'message' => ['required_if:action,message', 'prohibited_if:action,search', 'string', 'max:'.RentalAssistantModel::MESSAGE_LIMIT],
            'conversation' => ['required_if:action,search', 'nullable', 'string', 'max:6000'],
        ])->validate();
        $viewer = $request->user('sanctum')?->getKey();
        $owner = $viewer === null ? 'ip:'.$request->ip() : 'user:'.$viewer;
        $locale = in_array(app()->getLocale(), RentalAssistantCriteria::LANGUAGES, true) ? app()->getLocale() : 'lv';
        $state = [
            'filters' => [], 'question' => null, 'language' => $locale, 'ready' => false, 'turns' => 0,
        ];
        if (isset($data['conversation'])) {
            try {
                $stored = json_decode(Crypt::decryptString($data['conversation']), true, 16, JSON_THROW_ON_ERROR);
            } catch (DecryptException|\JsonException) {
                return response()->json(['code' => 'expired'], 422);
            }
            if (($stored['purpose'] ?? null) !== 'easyrent-rental-assistant-v1' || ($stored['owner'] ?? null) !== $owner
                || ($stored['expires'] ?? 0) <= now()->timestamp) {
                return response()->json(['code' => 'expired'], 422);
            }
            $state = $stored['state'];
        }

        if ($data['action'] === 'search') {
            if (! $state['ready']) {
                return response()->json(['code' => 'invalid_message'], 422);
            }
            $state['ready'] = false;
            $period = RentalAssistantCriteria::period($state['filters']);
            if (! $period) {
                $state['question'] = 'period';

                return $this->reply($owner, $state, 'question');
            }

            $matches = $search->search($state['filters'], $period, $viewer);

            return $this->reply($owner, $state, $matches ? 'results' : 'no_matches', [
                'matches' => $matches,
                'period' => array_map(fn ($instant) => $instant->getTimestampMs(), $period),
            ]);
        }

        if ($state['turns'] >= 12) {
            return response()->json(['code' => 'conversation_limit'], 422);
        }
        if (RentalAssistantModel::containsPrivateData($data['message'])) {
            return response()->json(['code' => 'private_data'], 422);
        }

        $types = $this->types();
        $change = $model->interpret($data['message'], $state, $types, $locale);
        $state['turns']++;
        $state['language'] = $change['language'];
        if ($change['question'] === 'scope') {
            return $this->reply($owner, $state, 'question', ['question' => 'scope']);
        }
        $state['ready'] = false;
        $state['question'] = $change['question'];

        $remove = $change['remove'];
        if (array_intersect(['budget_cents', 'budget_basis'], $remove)) {
            $remove = [...$remove, 'budget_cents', 'budget_basis'];
        }
        $state['filters'] = array_replace(array_diff_key($state['filters'], array_flip($remove)), $change['filters']);
        $state['question'] ??= $this->missing($state['filters'], $types);

        $state['ready'] = $state['question'] === null;

        return $this->reply($owner, $state, $state['ready'] ? 'confirm' : 'question', [
            'type_label' => $types[$state['filters']['type_id'] ?? 0] ?? null,
        ]);
    }

    private function missing(array $filters, array $types): ?string
    {
        return match (true) {
            empty($filters['city']) => 'city',
            RentalAssistantCriteria::period($filters) === null => 'period',
            isset($filters['budget_cents']) !== isset($filters['budget_basis']) => 'budget',
            isset($filters['type_id']) && ! isset($types[$filters['type_id']]) => 'type',
            default => null,
        };
    }

    private function types(): array
    {
        return TransportliedzieklsVeids::query()->whereNull('deactivated_at')->orderBy('veids_id')->limit(64)
            ->pluck('nosaukums', 'veids_id')
            ->map(fn ($name) => mb_strcut(Str::squish($name), 0, 80, 'UTF-8'))->all();
    }

    private function reply(string $owner, array $state, string $kind, array $extra = []): JsonResponse
    {
        $token = Crypt::encryptString(json_encode([
            'purpose' => 'easyrent-rental-assistant-v1',
            'owner' => $owner,
            'expires' => now()->addMinutes(30)->timestamp,
            'state' => $state,
        ], JSON_THROW_ON_ERROR));

        return response()->json([
            'kind' => $kind,
            'conversation' => $token,
            'language' => $state['language'],
            'question' => $state['question'],
            'filters' => (object) $state['filters'],
            ...$extra,
        ]);
    }
}
