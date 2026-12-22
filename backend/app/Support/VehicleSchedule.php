<?php

namespace App\Support;

use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;

final class VehicleSchedule
{
    // All intervals are half-open. Only calendar boundaries use local wall time.
    public function read(Transportlidzeklis $vehicle, CarbonImmutable $from, CarbonImmutable $until, bool $owner, bool $timeline = false): array
    {
        $bookings = RentalAvailability::overlapping($vehicle->rezervacijas(), $from, $until);
        if ($owner) {
            $bookings->select(['rezervacija_id', 'klients_id', 'sakuma_laiks', 'beigu_laiks', 'apmaksas_statuss',
                'expires_at', 'expired_at', 'cancelled_at', 'return_required', 'return_signed_at', 'pricing_snapshot', 'kopa_summa'])->with([
                'klients:klients_id,persona_id',
                'klients.persona:persona_id,vards,uzvards',
                'maksajumi:rezervacija_id,statuss,stripe_status,is_test,rekins',
            ]);
        } else {
            $bookings->blocking()->select(['sakuma_laiks', 'beigu_laiks']);
            if ($timeline) {
                $bookings->addSelect(['apmaksas_statuss', 'expires_at']);
            }
        }

        $events = [];
        $rows = $bookings->addSelect(['faktiskais_sakums', 'returned_at', 'no_show_reported_at'])->get();
        $overdue = $owner && $rows->contains(fn ($row) => $row->faktiskais_sakums && ! $row->returned_at && $row->beigu_laiks <= now());
        foreach ($rows as $booking) {
            $start = $booking->faktiskais_sakums?->min($booking->sakuma_laiks) ?? $booking->sakuma_laiks;
            $end = $booking->occupiedUntil() ?? $until;
            $interval = $this->interval($start, $end);
            if ($owner && $overdue && ! $booking->faktiskais_sakums && $booking->beigu_laiks > now()
                && $booking->reservation_status === 'confirmed') {
                $interval['conflict'] = true;
            }
            if ($timeline && $booking->apmaksas_statuss === 'neapmaksata' && $booking->expires_at) {
                $interval['temporary'] = true;
            }
            $events[] = $interval + ($owner ? $this->details($booking) : []);
        }
        $columns = $owner ? ['id', 'sakuma_laiks', 'beigu_laiks', 'reason'] : ['sakuma_laiks', 'beigu_laiks'];
        foreach (RentalAvailability::overlapping($vehicle->blocks(), $from, $until)->get($columns) as $block) {
            $events[] = $this->interval($block->sakuma_laiks, $block->beigu_laiks)
                + ($owner ? ['status' => 'blocked', 'id' => $block->id, 'reason' => $block->reason] : []);
        }
        foreach ($vehicle->blocked_dates ?? [] as $date) {
            if ($date >= $from->toDateString() && $date < $until->toDateString()) {
                $day = CarbonImmutable::parse($date, RentalPricing::ZONE);
                $events[] = $this->interval($day, $day->addDay())
                    + ($owner ? ['status' => 'blocked', 'id' => $date] : []);
            }
        }
        usort($events, fn ($a, $b) => $a['start'] <=> $b['start']);
        if ($owner) {
            return ['events' => $events];
        }

        $now = CarbonImmutable::now(RentalPricing::ZONE);
        $lead = config('rental.hold_minutes');
        $earliest = $now->utc()->startOfSecond()->addMinutes($lead)->ceilMinute()->getTimestampMs();
        $days = [];
        for ($day = $from; $day < $until; $day = $day->addDay()) {
            $bounds = $this->interval($day, $day->addDay());
            $cursor = max($earliest, $bounds['start']);
            $free = [];
            if ($vehicle->statuss === 'pieejams') {
                foreach ($events as $event) {
                    if ($event['start'] >= $bounds['end'] || $cursor >= $bounds['end']) {
                        break;
                    }
                    if ($event['start'] > $cursor) {
                        $free[] = [$cursor, $event['start']];
                    }
                    $cursor = max($cursor, $event['end']);
                }
                if ($cursor < $bounds['end']) {
                    $free[] = [$cursor, $bounds['end']];
                }
            }
            $status = match (true) {
                $day->addDay() <= $now => 'past',
                ! $free => 'busy',
                $free === [[$bounds['start'], $bounds['end']]] => 'free',
                default => 'partial',
            };
            $days[$day->toDateString()] = $bounds + compact('status', 'free');
            if ($timeline) {
                // Only paint the visible occupied minutes. Never expose a hold ID or deadline.
                $temporary = [];
                foreach ($events as $event) {
                    if (! empty($event['temporary'])) {
                        $a = max($event['start'], $bounds['start'], $earliest);
                        $b = min($event['end'], $bounds['end']);
                        if ($a < $b) {
                            $temporary[] = [$a, $b];
                        }
                    }
                }
                $days[$day->toDateString()]['temporary'] = $temporary;
            }
        }

        return ['days' => $days, 'lead_minutes' => $lead] + ($timeline ? ['server_time' => $now->getTimestampMs()] : []);
    }

    private function interval(CarbonInterface $start, CarbonInterface $end): array
    {
        return ['start' => $start->getTimestampMs(), 'end' => $end->getTimestampMs()];
    }

    private function details(Rezervacija $booking): array
    {
        $status = $booking->reservation_status;
        $payments = $booking->maksajumi;
        if (! in_array($status, ['confirmed', 'no_show_pending'], true)) {
            $legacy = ! $booking->expires_at && ! $booking->expired_at && ! $booking->cancelled_at
                && $payments->containsStrict('is_test', null);
            if ($legacy || ($status === 'pending_payment' && $payments->whereIn('stripe_status', ['processing', 'capturing', 'requires_capture'])->isNotEmpty())) {
                $status = 'processing';
            }

            return compact('status');
        }

        $client = $booking->klients?->persona;
        $payment = $payments->firstWhere('statuss', 'apstiprinats');
        return [
            'id' => $booking->getKey(),
            'status' => match (true) {
                (bool) $booking->no_show_reported_at => 'no_show_pending',
                (bool) $booking->return_signed_at => 'completed',
                (bool) $booking->returned_at => 'received',
                $booking->faktiskais_sakums && $booking->beigu_laiks <= now() => 'overdue',
                (bool) $booking->faktiskais_sakums => 'inUse',
                $booking->beigu_laiks <= now() => $booking->return_required ? 'uncollected' : 'completed',
                default => 'confirmed',
            },
            'plannedStart' => $booking->sakuma_laiks->getTimestampMs(),
            'plannedEnd' => $booking->beigu_laiks->getTimestampMs(),
            'actualStart' => $booking->faktiskais_sakums?->getTimestampMs(),
            'actualEnd' => $booking->returned_at?->getTimestampMs(),
            'client' => trim($client?->vards.' '.$client?->uzvards),
            'total' => $booking->kopa_summa,
            'pricing' => $booking->pricing_snapshot ? Arr::only($booking->pricing_snapshot,
                ['settings', 'unit', 'unit_price', 'units', 'paid_until', 'subtotal',
                    'discount_percent', 'discount_amount', 'applied_discount', 'rental_total', 'deposit_cents', 'deposit_terms', 'no_show', 'total']) : null,
            'test' => $payment?->is_test,
            'invoice' => (bool) $payment?->rekins,
        ];
    }
}
