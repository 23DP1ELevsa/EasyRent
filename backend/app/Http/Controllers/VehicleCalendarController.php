<?php

namespace App\Http\Controllers;

use App\Models\Persona;
use App\Models\Transportlidzeklis;
use App\Support\AccountRestrictions;
use App\Support\RentalAvailability;
use App\Support\RentalPricing;
use App\Support\VehicleSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VehicleCalendarController extends Controller
{
    public function availability(Request $request, VehicleSchedule $schedule, int $id)
    {
        return $this->range($request, $schedule, Transportlidzeklis::listed()->published()->findOrFail($id), false);
    }

    public function calendar(Request $request, VehicleSchedule $schedule, int $id)
    {
        return $this->range($request, $schedule, $this->owned($request, $id), true);
    }

    private function range(Request $request, VehicleSchedule $schedule, Transportlidzeklis $vehicle, bool $owner)
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after:1000-01-01'],
            'until' => ['required', 'date_format:Y-m-d', 'after:from', 'before:9999-12-31'],
        ]);
        $from = CarbonImmutable::parse($data['from'], RentalPricing::ZONE);
        $until = CarbonImmutable::parse($data['until'], RentalPricing::ZONE);
        abort_if($until > $from->addDays(42), 422, __('rental.too_large'));

        return response()->json($schedule->read($vehicle, $from, $until, $owner, ! $owner && $request->boolean('timeline')))
            ->header('Cache-Control', 'private, no-store');
    }

    public function nextAvailability(Request $request, VehicleSchedule $schedule, RentalPricing $pricing, int $id)
    {
        $vehicle = Transportlidzeklis::listed()->published()->with('discounts')->findOrFail($id);
        $period = RentalAvailability::period($request, optional: true);

        return response()->json($schedule->next($vehicle, $pricing, $period) + ['lookahead_days' => VehicleSchedule::LOOKAHEAD_DAYS])
            ->header('Cache-Control', 'private, no-store');
    }

    // Guests can preview the public price. Only the authenticated quote can issue a hold token.
    public function preview(Request $request, RentalPricing $pricing, int $id)
    {
        $vehicle = Transportlidzeklis::listed()->published()->findOrFail($id);
        [$start, $end] = RentalAvailability::period($request);
        RentalAvailability::checkStart($start);
        RentalAvailability::checkPeriod($vehicle, $start, $end, lock: false);

        return response()->json($pricing->quote($vehicle, $start, $end))->header('Cache-Control', 'no-store');
    }

    private function owned(Request $request, int $id, bool $lock = false): Transportlidzeklis
    {
        $actor = $request->user();
        if ($lock) {
            $actor = Persona::lockForUpdate()->findOrFail($actor->getKey());
            AccountRestrictions::assertCurrent($request->user(), $actor);
            AccountRestrictions::assertUnblocked($actor);
        }
        abort_unless($actor->loma === 'pakalpojumu_sniedzejs' && $actor->pakalpojumuSniedzejs, 403, __('app.providerOnly'));

        $vehicle = Transportlidzeklis::whereNull('archived_at')->where('statuss', '!=', Transportlidzeklis::DRAFT)
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        abort_unless((int) $vehicle->sniedzejs_id === (int) $actor->pakalpojumuSniedzejs->getKey(), 403, __('app.vehicleEditForbidden'));

        return $vehicle;
    }

    public function changeBlock(Request $request, int $id, ?string $block = null)
    {
        return DB::transaction(function () use ($request, $id, $block) {
            // Same account -> vehicle lock order as confirmation, Stripe and listing edits.
            $vehicle = $this->owned($request, $id, true);
            $record = null;
            if ($block !== null && str_contains($block, '-')) {
                // Editing an old all-day date promotes it to a timed block atomically.
                $dates = $vehicle->blocked_dates ?? [];
                abort_unless(in_array($block, $dates, true), 404);
                $vehicle->update(['blocked_dates' => array_values(array_diff($dates, [$block]))]);
            } elseif ($block !== null) {
                $record = $vehicle->blocks()->lockForUpdate()->findOrFail($block);
            }
            if ($request->isMethod('delete')) {
                $record?->delete();

                return response()->noContent();
            }

            [$start, $end] = RentalAvailability::period($request);
            $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
            RentalAvailability::checkPeriod($vehicle, $start, $end, blockId: $record?->id);
            $record ??= $vehicle->blocks()->make();
            $record->fill(['sakuma_laiks' => $start, 'beigu_laiks' => $end, 'reason' => $data['reason'] ?? null])->save();

            return response()->json(['id' => $record->id], $block === null ? 201 : 200);
        }, 3);
    }
}
