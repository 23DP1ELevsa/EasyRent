<?php

namespace App\Http\Controllers;

use App\Claims\RentalNotices;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\LietotajaIerobezojums as Restriction;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\TransportlidzeklaFoto;
use App\Support\Messaging;
use App\Support\PhotoJpeg;
use App\Support\ProviderTrust;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ChatController extends Controller
{
    private const PAGE_SIZE = 30;

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'archived' => 'sometimes|boolean',
            'q' => 'nullable|string|max:100',
            'cursor' => 'nullable|string|max:512',
        ]);
        $person = $request->user();
        $archiveColumn = (new ChatConversation)->archiveColumn($person);
        $counterparty = $this->counterpartyRelation($person);
        $query = $this->conversations($person)->with([
            'lastMessage' => fn ($q) => $q->withPhoto(),
        ])->withCount(['messages as unread' => fn ($q) => $q->incoming($person)->whereNull('read_at')]);
        $request->boolean('archived') ? $query->whereNotNull($archiveColumn) : $query->whereNull($archiveColumn);
        foreach (preg_split('/\s+/u', trim((string) $request->input('q')), 8, PREG_SPLIT_NO_EMPTY) ?: [] as $term) {
            $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($q) => $q->whereRaw("vehicle_name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('vehicle', fn ($vehicle) => $vehicle->whereRaw("(marka LIKE ? ESCAPE '!' OR modelis LIKE ? ESCAPE '!')", [$pattern, $pattern]))
                ->orWhereHas($counterparty, fn ($peer) => $peer->whereRaw("(vards LIKE ? ESCAPE '!' OR uzvards LIKE ? ESCAPE '!')", [$pattern, $pattern])));
        }
        $page = $query->orderByDesc('last_activity_at')->orderByDesc('id')->cursorPaginate(25);
        $restricted = $this->sendingRestricted($person);

        return $this->json([
            'items' => $page->getCollection()->map(fn ($thread) => $this->conversationData($thread, $person, $restricted) + [
                'last_message' => $thread->lastMessage ? $this->messageData($thread->lastMessage, $person) : null,
                'unread' => $thread->unread,
            ]),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'vehicle_id' => 'required_without:reservation_id|prohibits:reservation_id|integer|min:1',
            'reservation_id' => 'required_without:vehicle_id|prohibits:vehicle_id|integer|min:1',
        ]);
        $conversation = Messaging::open($request->user(), $request->integer('vehicle_id') ?: null, $request->integer('reservation_id') ?: null);

        return $this->json(['id' => $conversation->getKey()]);
    }

    public function history(Request $request, int $id): JsonResponse
    {
        $request->validate(['before' => 'sometimes|integer|min:1']);
        $person = $request->user();
        $before = $request->integer('before');
        $thread = $before
            ? ChatConversation::forParticipant($person)->findOrFail($id)
            : $this->conversations($person)->with('reservation')->findOrFail($id);
        $rows = $thread->messages()->withPhoto()->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();
        $data = [
            'messages' => $rows->take(self::PAGE_SIZE)->reverse()->values()->map(fn ($message) => $this->messageData($message, $person)),
            'older' => $rows->count() > self::PAGE_SIZE,
        ];
        if (! $before) {
            $booking = $thread->reservation;
            if (! $booking && $thread->vehicle_id) {
                $booking = Rezervacija::where('transportlidzeklis_id', $thread->vehicle_id)
                    ->whereHas('klients', fn ($q) => $q->where('persona_id', $thread->client_id))
                    ->orderByDesc('rezervacija_id')->first();
            }
            $data['conversation'] = $this->conversationData($thread, $person, $this->sendingRestricted($person)) + [
                'reservation' => $booking ? [
                    'id' => $booking->getKey(),
                    'status' => $this->bookingStatus($booking),
                ] : null,
            ];
        }

        return $this->json($data);
    }

    public function updates(Request $request): JsonResponse
    {
        $request->validate(['conversation' => 'sometimes|integer|min:1', 'after' => 'required_with:conversation|integer|min:0']);
        $person = $request->user();
        $id = $request->integer('conversation');
        $data = [];
        if ($id) {
            $thread = ChatConversation::forParticipant($person)->findOrFail($id, ['id', 'last_message_id']);
            $after = $request->integer('after');
            $rows = $thread->last_message_id > $after
                ? $thread->messages()->withPhoto()->where('id', '>', $after)->orderBy('id')->limit(self::PAGE_SIZE + 1)->get()
                : collect();
            $data = [
                'messages' => $rows->take(self::PAGE_SIZE)->map(fn ($message) => $this->messageData($message, $person)),
                'more' => $rows->count() > self::PAGE_SIZE,
                'read_through' => (int) $thread->messages()->where('sender_id', $person->getKey())->whereNotNull('read_at')->max('id'),
            ];
        } else {
            abort_unless(in_array($person->loma, ['klients', 'pakalpojumu_sniedzejs'], true), 404);
        }

        $incoming = ChatMessage::incoming($person);
        $unread = (clone $incoming)->whereNull('read_at');
        $latest = (clone $unread)->when($id, fn ($q) => $q->where('conversation_id', '!=', $id))
            ->latest('id')->first(['id', 'conversation_id']);

        return $this->json($data + [
            'unread' => $unread->count(),
            'latest_message_id' => max((int) $incoming->max('id'), (int) ChatMessage::where('sender_id', $person->getKey())->max('id')),
            'latest_outside' => $latest,
        ]);
    }

    public function send(Request $request, int $id): JsonResponse
    {
        $person = $request->user();
        $thread = ChatConversation::forParticipant($person)->findOrFail($id);
        $data = $request->validate([
            'client_key' => 'required|uuid',
            'body' => 'required_without:photo|nullable|string|max:4000',
            'photo' => [...array_filter(TransportlidzeklaFoto::fileRules(), fn ($rule) => $rule !== 'required'), 'required_without:body'],
        ], TransportlidzeklaFoto::fileMessages('photo'));
        $photo = isset($data['photo']) ? PhotoJpeg::fromUpload($data['photo']) : null;
        $message = Messaging::send($person, $thread, strtolower($data['client_key']), $data['body'] ?? null, $photo);

        return $this->json(['message' => $this->messageData($message, $person)], $message->wasRecentlyCreated ? 201 : 200);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $request->validate(['through' => 'required|integer|min:1']);
        $person = $request->user();
        Messaging::markRead($person, $id, $request->integer('through'));

        return $this->json([
            'unread' => ChatMessage::incoming($person)->whereNull('read_at')->count(),
            'notices_unread' => RentalNotices::unreadCount($person->getKey()),
        ]);
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        $request->validate(['archived' => 'required|boolean']);
        $person = $request->user();
        $thread = ChatConversation::forParticipant($person)->findOrFail($id);
        $archived = $request->boolean('archived');
        $thread->forceFill([$thread->archiveColumn($person) => $archived ? now() : null])->save();

        return $this->json(['archived' => $archived]);
    }

    public function photo(Request $request, int $id, int $message): Response
    {
        $thread = ChatConversation::forParticipant($request->user())->findOrFail($id);
        $file = $thread->messages()->findOrFail($message)->photo()->firstOrFail();

        return $file->privateResponse();
    }

    private function conversations(Persona $person): Builder
    {
        return ChatConversation::forParticipant($person)->with([
            $this->counterpartyRelation($person) => fn ($q) => $q->withExists(['restrictions as blocked' => fn ($r) => $r->blocking()]),
            'provider.pakalpojumuSniedzejs' => fn ($q) => $q->withExists('profilePhoto'),
            'vehicle.primaryPhoto' => fn ($q) => $q->select(
                'transportlidzekla_foto.foto_id', 'transportlidzekla_foto.transportlidzeklis_id', 'transportlidzekla_foto.content_hash'
            ),
        ]);
    }

    private function counterpartyRelation(Persona $person): string
    {
        return $person->loma === 'klients' ? 'provider' : 'client';
    }

    private function bookingStatus(Rezervacija $booking): string
    {
        if ($booking->reservation_status !== 'confirmed') {
            return $booking->reservation_status;
        }

        return match (true) {
            $booking->return_signed_at !== null => 'completed',
            $booking->returned_at !== null => 'returned',
            $booking->faktiskais_sakums !== null => 'in_use',
            default => 'confirmed',
        };
    }

    private function sendingRestricted(Persona $person): bool
    {
        return $person->restrictions()->active()->where('veids', Restriction::MESSAGING)->exists();
    }

    private function conversationData(ChatConversation $thread, Persona $person, bool $restricted): array
    {
        $peer = $thread->{$this->counterpartyRelation($person)};
        $vehicle = $thread->vehicle;
        $provider = $thread->provider?->pakalpojumuSniedzejs;
        $peerAvailable = $peer && ! $peer->blocked && $peer->profile_completed && $peer->hasVerifiedEmail();
        $listed = $vehicle?->isPublished() && ! $vehicle->archived_at && ! $vehicle->moderation_hidden_at
            && ($person->loma !== 'klients' || $peerAvailable);

        return [
            'id' => $thread->getKey(),
            'archived' => $thread->{$thread->archiveColumn($person)} !== null,
            'can_send' => $peerAvailable && ! $restricted,
            'send_restricted' => $restricted,
            'counterparty' => [
                'name' => $peer ? trim($peer->vards.' '.$peer->uzvards) : null,
                'photo_url' => $person->loma === 'klients' && $peerAvailable && $provider?->profile_photo_exists
                    ? ProviderTrust::photoUrl($provider->getKey()) : null,
            ],
            'vehicle' => [
                'id' => $thread->vehicle_id,
                'name' => $vehicle ? trim($vehicle->marka.' '.$vehicle->modelis) : $thread->vehicle_name,
                'photo_url' => $listed ? $vehicle->primaryPhoto?->publicUrl() : null,
                'listed' => $listed,
            ],
        ];
    }

    private function messageData(ChatMessage $message, Persona $person): array
    {
        $mine = (int) $message->sender_id === $person->getKey();

        return [
            'id' => $message->getKey(), 'mine' => $mine, 'body' => $message->body,
            'created_at' => $message->created_at->toISOString(),
            'read' => $message->read_at !== null,
            'photo_url' => $message->photo_exists
                ? route('messages.photo', ['id' => $message->conversation_id, 'message' => $message->getKey()], false) : null,
        ];
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
