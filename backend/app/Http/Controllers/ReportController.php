<?php

namespace App\Http\Controllers;

use App\Models\Atsauksme;
use App\Models\ChatMessage;
use App\Models\PakalpojumuSniedzejs;
use App\Models\ParkapumaZinojums as Report;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use App\Support\AccountRestrictions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'objekta_veids' => ['required', Rule::in(Report::TARGETS)],
            'objekta_id' => ['required_without:provider_id', 'integer', 'min:1'],
            'provider_id' => ['sometimes', 'required', 'integer', 'min:1', 'prohibits:objekta_id',
                Rule::prohibitedIf($request->input('objekta_veids') !== 'user')],
            'iemesls' => ['required', Rule::in($request->input('objekta_veids') === 'message' ? Report::MESSAGE_REASONS : Report::REASONS)],
            'apraksts' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $actor = $request->user();

        try {
            return DB::transaction(function () use ($actor, $data) {
                $fresh = Persona::whereKey($actor->getKey())->lockForUpdate()->firstOrFail();
                AccountRestrictions::assertCurrent($actor, $fresh);
                AccountRestrictions::assertUnblocked($fresh);

                $providerId = $data['provider_id'] ?? null;
                unset($data['provider_id']);
                $id = $providerId
                    ? (int) PakalpojumuSniedzejs::publicProfile()->findOrFail($providerId)->persona_id
                    : (int) $data['objekta_id'];
                $accessible = match ($data['objekta_veids']) {
                    'vehicle' => Transportlidzeklis::listed()->whereKey($id)->lockForUpdate()->first(),
                    'review' => Atsauksme::visible()->where(fn ($query) => $query
                        ->whereHas('transportlidzeklis', fn ($vehicle) => $vehicle->listed())
                        ->orWhere(fn ($trust) => $trust->fromCompletedRental()
                            ->whereHas('transportlidzeklis.sniedzejs', fn ($provider) => $provider->publicProfile())))
                        ->whereKey($id)->lockForUpdate()->first(),
                    'user' => $providerId ? (int) $fresh->getKey() !== $id : $this->canReportUser($fresh, $id),
                    'message' => ChatMessage::incoming($fresh)->whereKey($id)
                        ->whereHas('conversation', fn ($query) => $query->forParticipant($fresh)
                            ->whereColumn('chat_messages.sender_id', $fresh->loma === 'klients' ? 'provider_id' : 'client_id'))
                        ->where('sender_id', '!=', $fresh->getKey())->exists(),
                };
                abort_unless($accessible, 404, __('admin.report_target_missing'));
                if ($data['objekta_veids'] === 'message') {
                    // The reporter account is locked for the whole transaction, including duplicate checks.
                    abort_if(Report::where('persona_id', $fresh->getKey())->where('objekta_veids', 'message')
                        ->where('objekta_id', $id)->exists(), 409, __('admin.message_report_duplicate'));
                }
                $report = Report::create(['persona_id' => $fresh->getKey(), 'objekta_id' => $id] + $data);

                return response()->json(['id' => $report->getKey(), 'statuss' => $report->statuss ?? 'jauns'], 201);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, __('admin.report_duplicate'));
        }
    }

    private function canReportUser(Persona $actor, int $id): bool
    {
        if ((int) $actor->getKey() === $id || ! Persona::whereKey($id)->where('loma', '!=', 'administrators')->exists()) {
            return false;
        }

        if (PakalpojumuSniedzejs::publicProfile()->where('persona_id', $id)->exists()
            || Transportlidzeklis::listed()->whereHas('sniedzejs', fn ($query) => $query->where('persona_id', $id))->exists()
            || Atsauksme::visible()->whereHas('klients', fn ($query) => $query->where('persona_id', $id))
                ->whereHas('transportlidzeklis', fn ($query) => $query->listed())->exists()) {
            return true;
        }

        return match ($actor->loma) {
            'klients' => Rezervacija::whereIn('klients_id', $actor->klients()->select('klients_id'))
                ->whereHas('transportlidzeklis.sniedzejs', fn ($query) => $query->where('persona_id', $id))->exists(),
            'pakalpojumu_sniedzejs' => Rezervacija::whereHas('transportlidzeklis.sniedzejs', fn ($query) => $query->where('persona_id', $actor->getKey()))
                ->whereHas('klients', fn ($query) => $query->where('persona_id', $id))->exists(),
            default => false,
        };
    }
}
