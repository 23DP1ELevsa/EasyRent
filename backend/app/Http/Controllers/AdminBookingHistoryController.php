<?php

namespace App\Http\Controllers;

use App\Models\Rezervacija;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AdminBookingHistoryController extends Controller
{
    public function __invoke(Request $request, int $id): JsonResponse
    {
        $request->validate(['page' => ['integer', 'between:1,100000']]);
        Rezervacija::select('rezervacija_id')->findOrFail($id);

        // Project only timestamps and event codes. Statements, files, personal
        // details and signing credentials stay behind their own access checks.
        $events = DB::table('rezervacija')->where('rezervacija_id', $id)
            ->selectRaw("izveides_datums AS occurred, 'booking' AS source, 'created' AS event, rezervacija_id AS seq");
        foreach ([
            'cancelled_at' => 'cancelled', 'expired_at' => 'expired',
            'faktiskais_sakums' => 'inUse', 'returned_at' => 'received', 'return_signed_at' => 'completed',
            'no_show_reported_at' => 'no_show_pending', 'no_show_closed_at' => 'no_show',
        ] as $field => $event) {
            $events->unionAll(DB::table('rezervacija')->where('rezervacija_id', $id)->whereNotNull($field)
                ->selectRaw("$field, 'booking', '$event', rezervacija_id"));
        }
        foreach ([
            'pretenzijas_darbiba' => "created_at, 'claims', event, id",
            'drosibas_naudas_darbiba' => "created_at, 'deposit', event, id",
            'nodosanas_darbiba' => "laiks, 'handover', notikums, darbiba_id",
            'atdosanas_darbiba' => "laiks, 'return', notikums, darbiba_id",
            'maksajums' => "COALESCE(paid_at, updated_at, created_at), 'payment', statuss, maksajums_id",
            'nomas_ligums' => "izveides_datums, 'contract', 'created', rezervacija_id",
        ] as $table => $columns) {
            $events->unionAll(DB::table($table)->where('rezervacija_id', $id)->selectRaw($columns));
        }
        $events->unionAll(DB::table('parakstisanas_sesija')->where('dokuments_id', $id)->where('is_demo', true)
            ->selectRaw("COALESCE(pabeigts, piekrita), 'signing', statuss, meginajums_id"));
        $events->unionAll(DB::table('stripe_refunds')->whereIn('maksajums_id',
            DB::table('maksajums')->select('maksajums_id')->where('rezervacija_id', $id))
            ->selectRaw("COALESCE(refunded_at, requested_at), 'refund', status, stripe_refund_id"));

        $page = DB::query()->fromSub($events, 'events')->whereNotNull('occurred')
            ->orderByDesc('occurred')->orderBy('source')->orderByDesc('seq')->paginate(15)
            ->through(fn ($row) => [
                'at' => CarbonImmutable::parse($row->occurred, 'UTC')->toISOString(),
                'source' => $row->source, 'event' => $row->event,
            ]);

        return response()->json($page)->header('Cache-Control', 'private, no-store');
    }
}
