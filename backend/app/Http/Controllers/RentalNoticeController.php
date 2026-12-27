<?php

namespace App\Http\Controllers;

use App\Claims\RentalNotices;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RentalNoticeController extends Controller
{
    private function mine(Request $request): Builder
    {
        return DB::table('rental_notices')->where('persona_id', $request->user()->getKey());
    }

    public function index(Request $request)
    {
        $request->validate(['before' => 'sometimes|integer|min:1', 'count_only' => 'sometimes|boolean']);
        $query = $this->mine($request);
        $data = ['unread' => (clone $query)->whereNull('read_at')->count()];
        if (! $request->boolean('count_only')) {
            $rows = $query->leftJoin('chat_messages', 'chat_messages.id', '=', 'rental_notices.chat_message_id')
                ->when($request->integer('before'), fn ($q, $id) => $q->where('rental_notices.id', '<', $id))
                ->orderByDesc('rental_notices.id')->limit(21)->get(['rental_notices.*', 'chat_messages.conversation_id']);
            $data['items'] = $rows->take(20)->map(fn ($row) => [
                'id' => $row->id, 'booking' => $row->rezervacija_id, 'event' => $row->event,
                'conversation' => $row->conversation_id,
                'message' => $row->event === RentalNotices::CHAT_MESSAGE ? __('chat.incoming') : __('claims.'.$row->event),
                'target' => RentalNotices::target($row->event),
                'created_at' => CarbonImmutable::parse($row->created_at)->toISOString(), 'read' => $row->read_at !== null,
            ]);
            $data['more'] = $rows->count() > 20;
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, ?int $id = null)
    {
        $query = $this->mine($request);
        if ($id !== null) {
            $query->where('id', $id);
            abort_unless($query->exists(), 404);
        }
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['unread' => $this->mine($request)->whereNull('read_at')->count()]);
    }

    public function preferences(Request $request)
    {
        $person = $request->user()->fresh();
        abort_unless($person && ! $person->trashed(), 403);
        if ($request->isMethod('put')) {
            $person->forceFill($request->validate([
                'email_reminders' => 'required|boolean', 'email_updates' => 'required|boolean',
            ]))->saveOrFail();
        }

        return response()->json($person->only('email_reminders', 'email_updates'))->header('Cache-Control', 'private, no-store');
    }
}
