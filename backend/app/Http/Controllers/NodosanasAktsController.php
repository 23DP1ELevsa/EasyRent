<?php

namespace App\Http\Controllers;

use App\Contracts\RentalAgreement;
use App\Handover\HandoverPdf;
use App\Handover\Inspection;
use App\Handover\Photos;
use App\Handover\ReturnInspection;
use App\Handover\Workflow;
use App\Models\ParakstisanasSesija;
use App\Signing\InspectionDocument;
use App\Signing\ReturnDocument;
use App\Signing\Signing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class NodosanasAktsController extends Controller
{
    private function readable(Request $request, int $id): InspectionDocument
    {
        $doc = InspectionDocument::forRequest($request)::load($id);
        $adminPhoto = $request->routeIs('handover.photo', 'return.photo') && $request->user()->loma === 'administrators'
            && $request->user()->hasVerifiedEmail() && $doc->act?->statuss === 'completed'
            && $doc->rental->booking->claim()->exists();
        abort_unless(($adminPhoto || $doc->role($request->user())) && $doc->rental->booking->apmaksas_statuss === 'apmaksata', 404);

        return $doc;
    }

    public function show(Request $request, int $id)
    {
        $state = DB::transaction(function () use ($request, $id) {
            $doc = $this->readable($request, $id);
            $act = $doc->act;
            $rental = $doc->rental;
            $booking = $rental->booking;
            $role = $doc->role($request->user());
            $contract = RentalAgreement::snapshot($rental->agreement);
            $facts = $contract['facts'];
            $status = $act?->statuss ?? 'waiting';
            $privateDraft = $status === 'draft' && $role === 'nomnieks';
            $return = $doc instanceof ReturnDocument;
            $time = fn ($value) => $return ? $value?->toISOString() : HandoverPdf::time($value);
            $state = [
                'role' => $role, 'status' => $status, 'available' => $doc->available(),
                'early' => ! $return && $doc->early(), 'opens' => $return ? null : $time($doc->opens()),
                'planned' => $time($booking->sakuma_laiks), 'end' => $time($booking->beigu_laiks),
                'actual' => $time($return ? $booking->returned_at : $booking->faktiskais_sakums),
                'booking' => $id, 'number' => $act?->numurs, 'contract' => $rental->agreement->numurs,
                'version' => $act?->versija ?? 1, 'revision' => $act?->redakcija ?? 0,
            ];
            if ($return) {
                if (! $booking->faktiskais_sakums) {
                    return $state;
                }
                $source = $doc->baseline();
                $state += [
                    'returning' => true, 'started' => $time($booking->faktiskais_sakums),
                    'signedAt' => $time($booking->return_signed_at),
                    'overdue' => ! $booking->returned_at && $booking->beigu_laiks <= now(),
                ];
            }
            if ($privateDraft || (! $act && (! $state['available'] || $role === 'nomnieks'))) {
                return $state;
            }
            $inspection = $act?->apskate;
            $schema = $source['schema'] ?? Inspection::schema($facts['vehicle']);
            if ($return) {
                $state += ['before' => $source['inspection'], 'handover' => $source['number'],
                    'clauses' => ReturnInspection::clauses($contract)];
            }
            if (in_array($status, ['signing', 'completed'], true)) {
                $snapshot = $doc->frozen()->snapshot();
                abort_unless($snapshot['inspection'] === $inspection, 409);
                $schema = $snapshot['schema'];
            }
            $history = $act?->vesture()->latest('darbiba_id')->limit(100)->get()->map(fn ($event) => [
                'event' => $event->notikums, 'role' => $event->loma,
                'time' => $time($event->laiks), 'version' => $event->versija,
                'reason' => $event->izmainas['reason'] ?? null,
            ]);
            $versions = $act?->versijas()->orderByDesc('versija')->get(['versija', 'pdf_sha256']);
            $previous = [];
            if ($act && $act->versija > 1) {
                $previous = ParakstisanasSesija::where('dokumenta_tips', $doc::TYPE)
                    ->where('dokuments_id', $id)->where('is_demo', true)->where('versija', '!=', (string) $act->versija)
                    ->latest('meginajums_id')->get()->map(fn ($attempt) => [
                        'version' => $attempt->versija, 'role' => $attempt->loma,
                        'status' => $attempt->statuss, 'time' => $time($attempt->pabeigts),
                    ])->groupBy('version');
            }

            return $state + [
                'vehicle' => $facts['vehicle'], 'location' => $facts['location'],
                'parties' => ['iznomatajs' => $facts['owner'], 'nomnieks' => $facts['client']],
                'schema' => $schema, 'inspection' => $inspection, 'history' => $history ?? [],
                'versions' => $versions ?? [], 'previous' => $previous,
            ];
        });

        return response()->json($state)->header('Cache-Control', 'private, no-store');
    }

    public function change(Request $request, int $id)
    {
        Workflow::change($request, $id);

        return $this->show($request, $id);
    }

    public function photo(Request $request, int $id, int $photo)
    {
        $doc = $this->readable($request, $id);
        $act = $doc->act;
        abort_unless($act && ($act->statuss !== 'draft' || $doc->role($request->user()) === 'iznomatajs'), 404);
        $inspection = in_array($act->statuss, ['signing', 'completed'], true)
            ? $doc->frozen()->snapshot()['inspection'] : $act->apskate;
        $meta = collect($inspection['photos'])->firstWhere('id', $photo);
        abort_unless($meta, 404);

        return response(Photos::load($act, $meta), 200, [
            'Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store', 'X-Content-SHA256' => $meta['sha256'],
        ]);
    }

    public function review(Request $request, int $id)
    {
        $doc = $this->readable($request, $id);
        $doc->version();
        $row = $doc->frozen();

        return response()->json([
            'version' => $row->versija, 'document' => $row->snapshot()['document'],
            'review' => Signing::review($doc, $request->user()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function original(Request $request, int $id, int $version)
    {
        $doc = $this->readable($request, $id);
        $row = $doc->frozen($version, withPdf: true);
        foreach ($row->snapshot()['inspection']['photos'] as $meta) {
            Photos::load($doc->act, $meta);
        }

        return response($row->original(), 200, [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="'.$doc->act->numurs.'-v'.$version.'-lv.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-SHA256' => $row->pdf_sha256,
        ]);
    }
}
