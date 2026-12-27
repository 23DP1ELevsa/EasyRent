<?php

namespace App\Support;

use App\Claims\RentalNotices;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\LietotajaIerobezojums as Restriction;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use Illuminate\Support\Facades\DB;

final class Messaging
{
    public static function open(Persona $actor, ?int $vehicleId, ?int $reservationId): ChatConversation
    {
        $booking = $reservationId ? Rezervacija::with('klients', 'transportlidzeklis.sniedzejs')->findOrFail($reservationId) : null;
        if ($booking) {
            $vehicle = $booking->transportlidzeklis;
            $clientId = (int) $booking->klients->persona_id;
            $providerId = (int) $vehicle->sniedzejs->persona_id;
            $participant = match ($actor->loma) {
                'klients' => $clientId,
                'pakalpojumu_sniedzejs' => $providerId,
                default => null,
            };
            abort_unless($actor->getKey() === $participant, 404);
        } else {
            abort_unless($actor->loma === 'klients' && $actor->klients, 403);
            $vehicle = Transportlidzeklis::listed()->published()->with('sniedzejs')->findOrFail($vehicleId);
            $clientId = $actor->getKey();
            $providerId = (int) $vehicle->sniedzejs->persona_id;
        }
        abort_if($clientId === $providerId, 404);

        return DB::transaction(function () use ($actor, $booking, $vehicle, $clientId, $providerId) {
            self::assertCanSend($actor, $clientId, $providerId);
            $listing = Transportlidzeklis::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($booking || ($listing->isPublished() && ! $listing->archived_at && ! $listing->moderation_hidden_at), 404);
            $conversation = ChatConversation::query()
                ->where(['client_id' => $clientId, 'provider_id' => $providerId, 'vehicle_id' => $listing->getKey()])
                ->lockForUpdate()->first();
            if (! $conversation) {
                $conversation = new ChatConversation;
                $conversation->forceFill([
                    'client_id' => $clientId, 'provider_id' => $providerId, 'vehicle_id' => $listing->getKey(),
                    'vehicle_name' => trim($listing->marka.' '.$listing->modelis), 'last_activity_at' => now(),
                ]);
            }
            if ($booking) {
                $linked = Rezervacija::whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
                $conversation->reservation_id = $linked->getKey();
            }
            $conversation->save();

            return $conversation;
        }, 3);
    }

    public static function send(Persona $actor, ChatConversation $thread, string $key, ?string $body, ?string $photo): ChatMessage
    {
        return DB::transaction(function () use ($actor, $thread, $key, $body, $photo) {
            self::assertCanSend($actor, $thread->client_id, $thread->provider_id);
            $conversation = ChatConversation::forParticipant($actor)->lockForUpdate()->findOrFail($thread->getKey());
            $existing = $conversation->messages()->where('sender_id', $actor->getKey())->where('client_key', $key)->withPhoto()->first();
            if ($existing) {
                return $existing;
            }

            $time = now();
            $recipient = $conversation->counterpartyId($actor);
            $seconds = null;
            if ($actor->loma === 'klients') {
                $conversation->awaiting_reply_since ??= $time;
            } elseif ($conversation->awaiting_reply_since) {
                $seconds = max(0, $time->getTimestamp() - $conversation->awaiting_reply_since->getTimestamp());
                $conversation->awaiting_reply_since = null;
            }

            $message = $conversation->messages()->forceCreate([
                'sender_id' => $actor->getKey(), 'recipient_id' => $recipient, 'client_key' => $key,
                'body' => $body, 'created_at' => $time, 'response_seconds' => $seconds,
            ]);
            if ($photo !== null) {
                $message->photo()->forceCreate(['content' => base64_encode($photo)]);
            }
            $conversation->last_message_id = $message->getKey();
            $conversation->last_activity_at = $time;
            $conversation->save();
            RentalNotices::message($message->getKey(), $recipient);
            $message->photo_exists = $photo !== null;

            return $message;
        }, 3);
    }

    public static function markRead(Persona $actor, int $conversationId, int $through): void
    {
        DB::transaction(function () use ($actor, $conversationId, $through) {
            $conversation = ChatConversation::forParticipant($actor)->lockForUpdate()->findOrFail($conversationId);
            abort_unless($conversation->messages()->whereKey($through)->exists(), 404);
            $incoming = $conversation->messages()->incoming($actor)->where('id', '<=', $through)->whereNull('read_at');
            $time = now();
            DB::table('rental_notices')->where('persona_id', $actor->getKey())->whereNull('read_at')
                ->whereIn('chat_message_id', (clone $incoming)->select('id')->getQuery())
                ->update(['read_at' => $time]);
            $incoming->update(['read_at' => $time]);
        }, 3);
    }

    private static function assertCanSend(Persona $actor, int $clientId, int $providerId): void
    {
        $accounts = Persona::lockActiveAccounts($clientId, $providerId);
        $lockedActor = $accounts[$actor->getKey()];
        AccountRestrictions::assertCurrent($actor, $lockedActor);
        AccountRestrictions::assertAllowed($lockedActor, Restriction::MESSAGING);
        $recipient = $accounts[$actor->getKey() === $clientId ? $providerId : $clientId];
        abort_unless($accounts[$clientId]->loma === 'klients' && $accounts[$providerId]->loma === 'pakalpojumu_sniedzejs'
            && $lockedActor->profile_completed && $lockedActor->hasVerifiedEmail()
            && $recipient->profile_completed && $recipient->hasVerifiedEmail() && ! AccountRestrictions::block($recipient),
            409, __('chat.unavailable'));
    }
}
