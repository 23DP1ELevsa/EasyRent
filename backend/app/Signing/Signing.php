<?php

namespace App\Signing;

use App\Claims\RentalNotices;
use App\Identity\DemoEid;
use App\Identity\DemoSmartId;
use App\Models\DokumentaParaksts as Signature;
use App\Models\ParakstisanasSesija as Attempt;
use App\Models\ParakstitsDokuments as Completed;
use App\Models\Persona;
use App\Support\AccountRestrictions;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Signing
{
    public static function enabled(): bool
    {
        return app()->environment('local', 'testing', 'staging') && config('signing.mode') === 'demo';
    }

    public static function hasSignerName(Persona $user): bool
    {
        return filled($user->vards) && filled($user->uzvards);
    }

    private static function attempts(SignableDocument $document, string $role)
    {
        return Attempt::where($document->version())->where('loma', $role)->where('is_demo', true)
            ->latest('meginajums_id');
    }

    /** Issued only with the primary document, never with a translation or summary. */
    public static function review(SignableDocument $document, Persona $actor): ?array
    {
        if (! self::enabled() || ! $document->eligible() || ! self::hasSignerName($actor) || ! ($role = $document->role($actor))) {
            return null;
        }
        $binding = $document->binding();
        $proof = [
            'document' => $binding, 'user' => (int) $actor->getKey(), 'role' => $role,
            'previous' => self::attempts($document, $role)->value('sesija_id'),
            'generation' => (int) $actor->session_generation, 'until' => now()->addMinutes(30)->timestamp,
        ];

        return [
            'sha256' => $binding['sha256'],
            'token' => Crypt::encryptString(json_encode($proof, JSON_THROW_ON_ERROR)),
        ];
    }

    /** @param class-string<SignableDocument> $type */
    public static function change(string $type, int $id, Persona $actor, array $input, ?string $session = null): array
    {
        abort_unless(self::enabled(), 404);
        $result = DB::transaction(function () use ($type, $id, $actor, $input, $session) {
            $user = Persona::lockForUpdate()->findOrFail($actor->getKey());
            AccountRestrictions::assertCurrent($actor, $user);
            AccountRestrictions::assertUnblocked($user);
            abort_unless($user->profile_completed && $user->hasVerifiedEmail(), 403);
            $document = $type::load($id, lock: true);
            $role = $document->role($user);
            abort_unless($role, 403);
            abort_unless($document->eligible(), 409);
            $binding = $document->binding();
            $signatures = self::signatures($document, $binding, lock: true);
            abort_if(isset($signatures[$role]), 409);
            $latest = self::attempts($document, $role)->lockForUpdate()->first();
            if ($latest?->expired()) {
                $latest->finish('expired');
            }

            $event = null;
            if ($session === null) {
                abort_if($latest?->statuss === 'pending', 409);
                self::begin($document, $binding, $user, $role, $input, $latest?->sesija_id);
            } else {
                abort_unless($latest && $latest->sesija_id === $session
                    && (int) $latest->persona_id === (int) $user->getKey(), 404);
                if ($latest->statuss !== 'pending') {
                    return null;
                }
                abort_unless(self::matches($latest, $binding), 409);
                $event = self::advance($document, $binding, $user, $latest, $input['action'], $signatures);
                if ($event && $document instanceof RentalDocument) {
                    RentalNotices::parties($id, 'contract_'.$event, 'signature-'.$latest->getKey(), email: false);
                }
            }

            return [$document, $event];
        }, 3);
        // Persist an expired attempt even when the confirmation arrived late.
        abort_if($result === null, 409);

        return $result;
    }

    private static function begin(SignableDocument $document, array $binding, Persona $user, string $role, array $input, ?string $previous): void
    {
        try {
            $proof = json_decode(Crypt::decryptString($input['review']), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(409);
        }
        abort_unless(($proof['document'] ?? null) === $binding && $proof['user'] === (int) $user->getKey()
            && $proof['role'] === $role && $proof['until'] > now()->timestamp
            && $proof['generation'] === (int) $user->session_generation
            && $proof['previous'] === $previous && self::hasSignerName($user), 409);
        abort_unless($input['consent'] === true && $document->eligible(), 422);
        $provider = match ($input['method']) {
            'smart_id' => new DemoSmartId,
            'eid' => new DemoEid,
            default => abort(422),
        };
        $id = (string) Str::uuid();
        Attempt::forceCreate($binding + [
            'persona_id' => $user->getKey(), 'loma' => $role,
            'metode' => $input['method'], 'sesija_id' => $id,
            'kods' => $provider->begin($user->getKey(), $id),
            'solis' => $input['method'] === 'eid' ? 'insert' : 'ready',
            'piekrita' => now(), 'statuss' => 'pending',
            'expires_at' => $document->deadline()?->min(now()->addMinutes(2)) ?? now()->addMinutes(2),
        ]);
    }

    private static function advance(SignableDocument $document, array $binding, Persona $user, Attempt $attempt, string $action, array $signatures): ?string
    {
        $finish = ['cancel' => 'cancelled', 'reject' => 'rejected', 'simulate_error' => 'failed'];
        if (isset($finish[$action])) {
            $attempt->finish($finish[$action]);

            return $action === 'reject' ? 'rejected' : null;
        }
        if ($action === 'connect' || $action === 'check') {
            $connect = $action === 'connect';
            abort_unless($attempt->metode === 'eid' && $attempt->solis === ($connect ? 'insert' : 'connected'), 409);
            $attempt->solis = $connect ? 'connected' : 'ready';
            $attempt->saveOrFail();

            return null;
        }
        abort_unless($action === 'confirm' && $attempt->solis === 'ready'
            && $attempt->kods && ! $attempt->expired() && $document->eligible() && self::hasSignerName($user), 409);
        $attempt->finish('signed');
        $signature = Signature::forceCreate($binding + [
            'persona_id' => $user->getKey(), 'loma' => $attempt->loma,
            'vards' => (string) $user->vards, 'uzvards' => (string) $user->uzvards,
            'metode' => $attempt->metode, 'statuss' => 'signed',
            'meginajums_id' => $attempt->getKey(), 'operacija_id' => (string) Str::uuid(),
            'parakstits' => $attempt->pabeigts,
        ]);
        $signatures[$attempt->loma] = $signature->details();
        if (count($signatures) < count($document->parties())) {
            return 'signed';
        }

        // If the appendix fails, roll back the second signature too. Its session
        // can then be retried without leaving an inaccessible completed document.
        ksort($signatures);
        if ($document instanceof OnSigningCompleted) {
            $document->complete($signature);
        }
        $bytes = $document->finalPdf($signatures, $binding['sha256']);
        Completed::forceCreate($binding + [
            'pdf_sha256' => hash('sha256', $bytes),
            'saturs' => self::prefix($binding, $signatures).$bytes,
        ]);

        return 'completed';
    }

    private static function matches(Attempt|Signature|Completed $row, array $binding): bool
    {
        return $row->numurs === $binding['numurs'] && $row->snapshot_sha256 === $binding['snapshot_sha256']
            && $row->sha256 === $binding['sha256'] && $row->is_demo;
    }

    public static function signatures(SignableDocument $document, array $binding, bool $lock = false, bool $isoTime = false): array
    {
        $signed = Signature::where($document->version())->where('is_demo', true)
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $result = [];
        foreach ($signed as $signature) {
            abort_unless(self::matches($signature, $binding) && $signature->statuss === 'signed'
                && ($document->parties()[$signature->loma] ?? null) === (int) $signature->persona_id, 409);
            $result[$signature->loma] = $signature->details();
            if ($isoTime) {
                $result[$signature->loma]['signed_at'] = $signature->parakstits->toISOString();
            }
        }
        ksort($result);

        return $result;
    }

    private static function prefix(array $binding, array $signatures): string
    {
        return hash('sha256', json_encode([$binding, $signatures], JSON_THROW_ON_ERROR))."\n";
    }

    public static function complete(SignableDocument $document): bool
    {
        if (! Completed::where($document->version())->where('is_demo', true)->exists()) {
            return false;
        }
        self::download($document);

        return true;
    }

    public static function download(SignableDocument $document): array
    {
        $file = Completed::where($document->version())->where('is_demo', true)->firstOrFail();
        $binding = $document->binding();
        $signatures = self::signatures($document, $binding);
        abort_unless(self::matches($file, $binding) && count($signatures) === count($document->parties()), 409);
        $prefix = self::prefix($binding, $signatures);
        $payload = $file->saturs;
        $bytes = substr($payload, strlen($prefix));
        abort_unless(str_starts_with($payload, $prefix) && hash_equals($file->pdf_sha256, hash('sha256', $bytes)), 409);

        return [$bytes, $file->pdf_sha256];
    }
}
