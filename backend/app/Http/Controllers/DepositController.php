<?php

namespace App\Http\Controllers;

use App\Claims\ClaimWorkflow;
use App\Models\DrosibasNauda;
use App\Models\Rezervacija;
use Illuminate\Http\Request;

final class DepositController extends Controller
{
    public function evidence(Request $request, int $id, int $file)
    {
        $booking = Rezervacija::findOrFail($id);
        ClaimWorkflow::authorize($request->user(), $booking);
        $image = $booking->deposit()->firstOrFail()->evidence()->findOrFail($file);

        return response(base64_decode($image->content, true), 200, [
            'Content-Type' => $image->mime_type,
            'Content-Disposition' => 'attachment; filename="evidence-'.$file.'.'.explode('/', $image->mime_type)[1].'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function change(Request $request, int $id, string $action)
    {
        ClaimWorkflow::change($request, $id, $action === 'request' ? 'legacy' : $action, compat: true);
        $deposit = DrosibasNauda::with(['history', 'evidence:id,rezervacija_id,mime_type'])->findOrFail($id);

        return response()->json($deposit)->header('Cache-Control', 'private, no-store');
    }
}
