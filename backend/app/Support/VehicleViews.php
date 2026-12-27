<?php

namespace App\Support;

use App\Models\Transportlidzeklis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class VehicleViews
{
    private const WINDOW_MINUTES = 30;

    public static function record(Request $request, Transportlidzeklis $vehicle, ?int $viewer): void
    {
        if (! $request->isMethod('GET') || ($viewer !== null && $viewer === (int) $vehicle->sniedzejs?->persona_id)) {
            return;
        }

        $visitor = hash_hmac('sha256', $viewer === null ? 'ip:'.$request->ip() : 'user:'.$viewer, config('app.key'));
        DB::transaction(function () use ($vehicle, $visitor) {
            $id = $vehicle->getKey();
            if (! Transportlidzeklis::listed()->published()->whereKey($id)->lockForUpdate()->first(['transportlidzeklis_id'])) {
                return;
            }

            $now = now();
            $key = ['transportlidzeklis_id' => $id, 'visitor' => $visitor];
            $receipts = DB::table('vehicle_view_receipts');
            $last = (clone $receipts)->where($key)->value('viewed_at');
            if ($last !== null && $last > $now->copy()->subMinutes(self::WINDOW_MINUTES)->toDateTimeString()) {
                return;
            }

            $receipts->upsert([$key + ['viewed_at' => $now]], array_keys($key), ['viewed_at']);
            DB::table('transportlidzeklis')->where('transportlidzeklis_id', $id)->increment('views_count');
        }, 3);
    }

    public static function prune(): void
    {
        DB::table('vehicle_view_receipts')->where('viewed_at', '<=', now()->subMinutes(self::WINDOW_MINUTES))->delete();
    }
}
