<?php

namespace App\Http\Controllers;

use App\Contracts\RentalAgreement;
use App\Signing\InspectionDocument;
use App\Signing\RentalDocument;
use App\Signing\SignableDocument;
use App\Signing\Signing;
use App\Signing\SigningNotices;
use App\Signing\SigningState;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ParakstsController extends Controller
{
    private function readable(Request $request, int $id): SignableDocument
    {
        if ($request->routeIs('handover.*', 'return.*')) {
            $document = InspectionDocument::forRequest($request)::load($id);
            $adminDownload = $request->routeIs('handover.final', 'return.final') && $request->user()->loma === 'administrators'
                && $request->user()->hasVerifiedEmail() && $document->act?->statuss === 'completed'
                && $document->rental->booking->claim()->exists();
            abort_unless(($adminDownload || $document->role($request->user())) && $document->rental->booking->apmaksas_statuss === 'apmaksata', 404);
            $document->version();

            return $document;
        }
        $document = RentalDocument::load($id);
        $user = $request->user();
        abort_unless($document->booking->apmaksas_statuss === 'apmaksata'
            && ($document->role($user) || $user->loma === 'administrators'), 404);
        RentalAgreement::read($document->agreement, 'lv');

        return $document;
    }

    public function show(Request $request, int $id)
    {
        try {
            $state = DB::transaction(fn () => SigningState::for($this->readable($request, $id), $request->user()));
        } catch (DecryptException) {
            abort(409);
        }

        return response()->json($state)->header('Cache-Control', 'private, no-store');
    }

    public function change(Request $request, int $id, ?string $session = null)
    {
        abort_unless(Signing::enabled(), 404);
        $rules = $session === null ? [
            'review' => 'required|string|max:4096',
            'method' => 'required|in:smart_id,eid',
            'consent' => 'required|accepted',
        ] : ['action' => 'required|in:connect,check,confirm,cancel,reject,simulate_error'];
        abort_if(array_diff_key($request->all(), $rules), 422);
        $input = $request->validate($rules);
        try {
            $type = $request->routeIs('handover.*', 'return.*') ? InspectionDocument::forRequest($request) : RentalDocument::class;
            [$document, $event] = Signing::change($type, $id, $request->user(), $input, $session);
        } catch (DecryptException) {
            abort(409);
        }
        if ($event && $document instanceof RentalDocument) {
            SigningNotices::send($document->agreement, $event, $request->user()->getKey());
        }

        return $this->show($request, $id);
    }

    public function download(Request $request, int $id)
    {
        $document = $this->readable($request, $id);
        try {
            [$bytes, $digest] = Signing::download($document);
        } catch (DecryptException) {
            abort(409);
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.($document instanceof InspectionDocument ? $document->act : $document->agreement)->numurs.'-lv-demo.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'X-Content-SHA256' => $digest,
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
