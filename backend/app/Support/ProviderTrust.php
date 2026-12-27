<?php

namespace App\Support;

use App\Identity\IdentityVerification;
use App\Models\ChatMessage;
use App\Models\PakalpojumuSniedzejs;

final class ProviderTrust
{
    public static function summary(int $providerId): ?array
    {
        $provider = PakalpojumuSniedzejs::publicProfile()
            ->with('persona:persona_id,vards,uzvards,loma,created_at,email_verified_at,profile_completed')
            ->withExists('profilePhoto')->find($providerId);
        if (! $provider) {
            return null;
        }

        $person = $provider->persona;
        $ratings = $provider->reviews()->visible()->fromCompletedRental()->toBase()
            ->selectRaw('COUNT(*) as review_count, AVG(vertejums) as average_rating')->first();
        $replies = ChatMessage::where('sender_id', $person->getKey())->whereNotNull('response_seconds')
            ->toBase()->selectRaw('COUNT(*) as samples, AVG(response_seconds) as average_seconds')->first();

        return [
            'id' => $provider->getKey(),
            'name' => trim($person->vards.' '.$person->uzvards),
            'photo_url' => $provider->profile_photo_exists ? self::photoUrl($providerId) : null,
            'verification_status' => IdentityVerification::publicStatus($person),
            'average_rating' => $ratings->average_rating === null ? null : round((float) $ratings->average_rating, 2),
            'review_count' => (int) $ratings->review_count,
            'completed_rentals' => $provider->reservations()->successfullyCompleted()
                ->whereHas('klients', fn ($client) => $client->where('persona_id', '!=', $person->getKey()))->count(),
            'member_since' => $person->created_at?->toDateString(),
            'average_reply_seconds' => $replies->samples >= 3 ? (int) round($replies->average_seconds) : null,
        ];
    }

    public static function photoUrl(int $providerId): string
    {
        return route('providers.photo', ['id' => $providerId], false);
    }
}
