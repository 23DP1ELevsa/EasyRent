<?php

namespace App\Support;

use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;

final class VehicleSchedule
{
    public const LOOKAHEAD_DAYS = 90;

    private function events(Transportlidzeklis $vehicle, CarbonImmutable $from, CarbonImmutable $until, bool $owner, bool $timeline = false): array
    {
        if ($owner) {
            $bookings = RentalAvailability::overlapping($vehicle->rezervacijas(), $from, $until);
            $bookings->select(['rezervacija_id', 'klients_id', 'sakuma_laiks', 'beigu_laiks', 'apmaksas_statuss',
                'expires_at', 'expired_at', 'cancelled_at', 'return_required', 'return_signed_at', 'pricing_snapshot', 'kopa_summa'])->with([
                'klients:klients_id,persona_id',
                'klients.persona:persona_id,vards,uzvards',
                'maksajumi:rezervacija_id,statuss,stripe_status,is_test,rekins',
            ]);
        } else {
            $bookings = RentalAvailability::conflicts($vehicle->rezervacijas(), $from, $until)
                ->select(['sakuma_laiks', 'beigu_laiks']);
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
        foreach (RentalAvailability::conflicts($vehicle->blocks(), $from, $until)->get($columns) as $block) {
            $events[] = $this->interval($block->sakuma_laiks, $block->beigu_laiks)
                + ($owner ? ['status' => 'blocked', 'id' => $block->id, 'reason' => $block->reason] : []);
        }
        foreach (RentalAvailability::blockedDays($vehicle, $from, $until) as $date => [$start, $end]) {
            $events[] = $this->interval($start, $end)
                + ($owner ? ['status' => 'blocked', 'id' => $date] : []);
        }
        usort($events, fn ($a, $b) => $a['start'] <=> $b['start']);

        return $events;
    }

    // All intervals are half-open. Calendar boundaries use Riga wall time.
    public function read(Transportlidzeklis $vehicle, CarbonImmutable $from, CarbonImmutable $until, bool $owner, bool $timeline = false): array
    {
        $events = $this->events($vehicle, $from, $until, $owner, $timeline);
        if ($owner) {
            return ['events' => $events];
        }

        $now = CarbonImmutable::now(RentalPricing::ZONE);
        $lead = config('rental.hold_minutes');
        $earliest = RentalAvailability::earliestPickup($now)->ceilMinute()->getTimestampMs();
        $days = [];
        for ($day = $from; $day < $until; $day = $day->addDay()) {
            $bounds = $this->interval($day, $day->addDay());
            $free = $vehicle->isPublished()
                ? iterator_to_array(RentalAvailability::freeIntervals($events, max($earliest, $bounds['start']), $bounds['end']))
                : [];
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

    public function next(Transportlidzeklis $vehicle, RentalPricing $pricing, ?array $period): array
    {
        $earliest = RentalAvailability::earliestPickup()->ceilMinute();
        $from = $period ? $earliest->max($period[0]) : $earliest;
        $duration = $period ? $period[1]->timestamp - $period[0]->timestamp : null;
        $lastPickup = $from->addDays(self::LOOKAHEAD_DAYS);
        $limit = CarbonImmutable::createFromTimestampMsUTC(RentalAvailability::LAST_MINUTE);
        $until = $lastPickup->addSeconds($duration ?? 172800)->min($limit);
        if ($until <= $from) {
            return ['period' => null];
        }
        $events = $this->events($vehicle, $from, $until, false);

        foreach (RentalAvailability::freeIntervals($events, $from->getTimestampMs(), $until->getTimestampMs()) as [$a, $b]) {
            $start = CarbonImmutable::createFromTimestampMsUTC($a)->ceilMinute();
            if ($start >= $lastPickup) {
                break;
            }
            $end = $duration === null ? $pricing->suggestedReturn($vehicle, $start) : $start->addSeconds($duration);
            if ($end->getTimestampMs() <= $b) {
                $quote = $pricing->quote($vehicle, $start, $end);

                return ['period' => $this->interval($start, $end) + ['unit' => $quote['unit'], 'paid_until' => $quote['paid_until']]];
            }
        }

        return ['period' => null];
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
