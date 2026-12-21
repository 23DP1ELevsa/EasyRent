<?php

namespace App\Signing;

use App\Mail\SigningMail;
use App\Models\NomasLigums;
use App\Models\Persona;
use Illuminate\Support\Facades\Mail;

final class SigningNotices
{
    public static function paid(int $id): void
    {
        if (! Signing::enabled()) {
            return;
        }

        try {
            if ($agreement = NomasLigums::find($id)) {
                self::send($agreement, 'required');
            }
        } catch (\Throwable) {
            // Notification failures cannot change the payment decision.
            logger()->warning('Signing reminder unavailable', ['reservation' => $id]);
        }
    }

    public static function send(NomasLigums $agreement, string $event, ?int $actor = null): void
    {
        foreach ([$agreement->nomnieks_id, $agreement->iznomatajs_id] as $id) {
            if ((int) $id === $actor && $event !== 'completed') {
                continue;
            }
            try {
                $recipient = Persona::find($id);
                if (! $recipient?->epasts || ! $recipient->hasVerifiedEmail()) {
                    continue;
                }
                $locale = $recipient->preferred_locale ?: config('app.locale');
                Mail::to($recipient->epasts)->locale($locale)->send(
                    new SigningMail($agreement->getKey(), $agreement->numurs, $event)
                );
            } catch (\Throwable) {
                logger()->warning('Signing notice failed', ['reservation' => $agreement->getKey(), 'event' => $event]);
            }
        }
    }
}
