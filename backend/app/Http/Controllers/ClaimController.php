<?php

namespace App\Http\Controllers;

use App\Claims\ClaimDocuments;
use App\Claims\ClaimWorkflow;
use App\Models\AtdosanasAkts;
use App\Models\NodosanasAkts;
use App\Models\ParakstisanasSesija;
use App\Models\Pretenzija;
use App\Models\PretenzijasPieradijums;
use App\Models\Rezervacija;
use App\Signing\RentalDocument;
use App\Signing\Signing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ClaimController extends Controller
{
    public function show(Request $request, int $id)
    {
        $state = DB::transaction(function () use ($request, $id) {
            $booking = Rezervacija::findOrFail($id);
            $user = $request->user();
            ClaimWorkflow::authorize($user, $booking);
            $case = $booking->claim;
            abort_unless($booking->apmaksas_statuss === 'apmaksata' && ($case || $booking->canCancelPaid() ||
                ($user->loma === 'pakalpojumu_sniedzejs' && ($booking->return_signed_at ||
                    (! $booking->faktiskais_sakums && isset($booking->pricing_snapshot['no_show']))))), 404);
            $case?->load('history.evidence:id,event_id,mime_type');
            $booking->load(['ligums', 'deposit.history', 'deposit.evidence:id,rezervacija_id,mime_type',
                'maksajumi:maksajums_id,rezervacija_id,statuss,summa,paid_at,is_test,stripe_status,refund_status,rekins',
                'maksajumi.refunds']);
            $booking->setAttribute('can_cancel_paid', $booking->canCancelPaid());
            $booking->unsetRelation('claim')->append('reservation_status');
            $state = [
                'booking' => $booking, 'claim' => $case, 'server_time' => now(),
                'can_review' => $case?->canReview() ?? false,
                'signed' => $booking->ligums && Signing::complete(RentalDocument::load($id)),
            ];
            if ($booking->return_signed_at) {
                $state['comparison'] = ClaimDocuments::inspection($booking);
            }
            if ($user->loma === 'administrators') {
                $booking->load(['klients.persona:persona_id,vards,uzvards,epasts',
                    'transportlidzeklis:transportlidzeklis_id,sniedzejs_id,marka,modelis',
                    'transportlidzeklis.sniedzejs:sniedzejs_id,persona_id',
                    'transportlidzeklis.sniedzejs.persona:persona_id,vards,uzvards,epasts']);
                $state['documents'] = $this->documentHistory($id);
            }

            return $state;
        });

        return response()->json($state)->header('Cache-Control', 'private, no-store');
    }

    private function documentHistory(int $id): array
    {
        $events = [];
        foreach (['nodosanas_akts' => NodosanasAkts::class, 'atdosanas_akts' => AtdosanasAkts::class] as $type => $model) {
            $act = $model::where('statuss', 'completed')->find($id);
            if ($act) {
                foreach ($act->vesture()->orderBy('darbiba_id')->get() as $row) {
                    $events[] = [
                        'document' => $type, 'version' => $row->versija, 'event' => $row->notikums,
                        'role' => $row->loma, 'created_at' => $row->laiks, 'persona_id' => $row->persona_id,
                        'reason' => $row->izmainas['reason'] ?? null,
                    ];
                }
            }
        }
        foreach (ParakstisanasSesija::where('dokuments_id', $id)->where('is_demo', true)->orderBy('meginajums_id')->get() as $attempt) {
            $events[] = [
                'document' => $attempt->dokumenta_tips, 'version' => $attempt->versija, 'event' => $attempt->statuss,
                'role' => $attempt->loma, 'created_at' => $attempt->pabeigts ?? $attempt->piekrita,
                'persona_id' => $attempt->persona_id, 'method' => $attempt->metode,
            ];
        }

        return $events;
    }

    public function change(Request $request, int $id, string $action)
    {
        ClaimWorkflow::change($request, $id, $action);

        return $this->show($request, $id);
    }

    public function evidence(Request $request, int $id, int $file)
    {
        ClaimWorkflow::authorize($request->user(), Rezervacija::findOrFail($id));
        $events = Pretenzija::findOrFail($id)->history()->select('id')->reorder();
        $image = PretenzijasPieradijums::whereIn('event_id', $events)->findOrFail($file);

        return response(base64_decode($image->content, true), 200, [
            'Content-Type' => $image->mime_type,
            'Content-Disposition' => 'attachment; filename="claim-'.$file.'.'.explode('/', $image->mime_type)[1].'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
