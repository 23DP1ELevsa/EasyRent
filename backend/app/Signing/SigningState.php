<?php

namespace App\Signing;

use App\Models\ParakstisanasSesija as Attempt;
use App\Models\ParakstitsDokuments as Completed;
use App\Models\Persona;
use App\Support\RentalPricing;

final class SigningState
{
    public static function for(SignableDocument $document, Persona $actor): array
    {
        $role = $document->role($actor);
        $enabled = Signing::enabled();
        $eligible = $enabled && $role && $document->eligible();
        $available = $eligible && Signing::hasSignerName($actor);
        $attempts = Attempt::where($document->version())->where('is_demo', true)
            ->latest('meginajums_id')->get();
        $binding = $attempts->isEmpty() ? null : $document->binding();
        $signed = $binding ? Signing::signatures($document, $binding, isoTime: $document instanceof ReturnDocument) : [];
        $parties = [];
        $session = null;
        $history = [];
        foreach ($attempts as $attempt) {
            $expired = $attempt->expired();
            $status = $expired ? 'expired' : $attempt->statuss;
            $time = $expired ? $attempt->expires_at : ($attempt->pabeigts ?? $attempt->piekrita);
            $history[] = [
                'role' => $attempt->loma, 'method' => $attempt->metode, 'status' => $status,
                'time' => $document instanceof ReturnDocument ? $time->toISOString()
                    : $time->setTimezone(RentalPricing::ZONE)->format('d/m/y H:i'),
            ];
            $parties[$attempt->loma] ??= $status;
            if ($available && $attempt->loma === $role && $status === 'pending'
                && (int) $attempt->persona_id === (int) $actor->getKey()) {
                abort_unless($attempt->sha256 === $binding['sha256']
                    && $attempt->snapshot_sha256 === $binding['snapshot_sha256'], 409);
                $session = [
                    'id' => $attempt->sesija_id, 'step' => $attempt->solis, 'method' => $attempt->metode,
                    'challenge' => $attempt->kods, 'expires_at' => $attempt->expires_at, 'server_time' => now(),
                ];
            }
        }
        foreach ($document->parties() as $key => $id) {
            $parties[$key] ??= 'unsigned';
        }
        $count = count($signed);
        $status = match (true) {
            $count === count($parties) => 'completed',
            in_array('rejected', $parties, true) => 'rejected',
            $count === 0 => 'unsigned',
            default => 'waiting_'.array_key_first(array_diff_key($parties, $signed)),
        };

        return [
            'enabled' => $enabled, 'is_demo' => true, 'role' => $role,
            'can_sign' => $available && ! isset($signed[$role]),
            'name_required' => $eligible && ! $available && ! isset($signed[$role]),
            'status' => $status, 'count' => $count, 'parties' => $parties,
            'signatures' => $signed, 'history' => $history, 'session' => $session,
            'sha256' => $binding['sha256'] ?? null,
            'final_sha256' => $status === 'completed'
                ? Completed::where($document->version())->where('is_demo', true)->value('pdf_sha256') : null,
        ];
    }
}
