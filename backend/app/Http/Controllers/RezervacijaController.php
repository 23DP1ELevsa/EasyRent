<?php

namespace App\Http\Controllers;

use App\Contracts\RentalAgreement;
use App\Models\DrosibasNauda;
use App\Models\Maksajums;
use App\Models\LietotajaIerobezojums as Restriction;
use App\Support\AccountRestrictions;
use App\Models\Klients;
use App\Models\PakalpojumuSniedzejs;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\Transportlidzeklis;
use App\Payments\PaymentInProgress;
use App\Payments\StripeGateway;
use App\Payments\StripePayments;
use App\Support\RentalAvailability;
use App\Support\RentalPricing;
use App\Support\ReservationInvoice;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RezervacijaController extends Controller
{
    private function resolveClientTimezone(Request $request): \DateTimeZone
    {
        $timezone = trim((string) $request->header('X-Timezone', ''));

        if ($timezone !== '') {
            try {
                return new \DateTimeZone($timezone);
            } catch (\Throwable $e) {
            }
        }

        return new \DateTimeZone((string) config('app.timezone', 'UTC'));
    }

    private function parseClientDateTime(string $value, Request $request): Carbon
    {
        return Carbon::parse($value, $this->resolveClientTimezone($request))->utc()->startOfSecond();
    }

    public function index(Request $request)
    {
        $persona = $request->user();

        if (!$persona) {
            return response()->json(['message' => __('app.authenticationRequired')], 401);
        }

        $party = fn ($query) => $query->withTrashed()->select('persona_id', 'vards', 'uzvards', 'deleted_at');
        $query = Rezervacija::with([
            'ligums' => fn ($q) => $q->where($persona->loma === 'klients' ? 'nomnieks_id' : 'iznomatajs_id', $persona->getKey()),
            'claim', 'deposit.history', 'deposit.evidence:id,rezervacija_id,mime_type',
            'klients:klients_id,persona_id',
            'klients.persona' => $party,
            'transportlidzeklis.sniedzejs:sniedzejs_id,persona_id',
            'transportlidzeklis.sniedzejs.persona' => $party,
            'transportlidzeklis.veids',
        ])->withExists(['maksajumi as invoice_available' => fn ($query) => $query
            ->where('statuss', 'apstiprinats')->whereNotNull('rekins')])->orderByDesc('izveides_datums');

        $reviewable = collect();
        if ($persona->loma === 'klients') {
            $klients = $this->resolveAuthorizedClient($request);
            if ($klients instanceof \Illuminate\Http\JsonResponse) {
                return $klients;
            }

            $query->where('klients_id', $klients->klients_id)
                ->with('review:atsauksme_id,rezervacija_id,vertejums,komentars,moderation_hidden_at');

            if (! $persona->restrictions()->active()->where('veids', Restriction::REVIEW)->exists()) {
                $reviewable = $klients->rezervacijas()->successfullyCompleted()
                    ->whereHas('transportlidzeklis.sniedzejs', fn ($provider) => $provider->publicProfile()
                        ->where('persona_id', '!=', $persona->getKey()))
                    ->pluck('rezervacija_id')->flip();
            }
        } elseif ($persona->loma === 'pakalpojumu_sniedzejs') {
            $sniedzejs = $this->resolveAuthorizedProvider($request);
            if ($sniedzejs instanceof \Illuminate\Http\JsonResponse) {
                return $sniedzejs;
            }

            $query->visibleToProvider()->whereHas('transportlidzeklis', function ($transportQuery) use ($sniedzejs) {
                $transportQuery->where('sniedzejs_id', $sniedzejs->sniedzejs_id);
            });
        } else {
            return response()->json(['message' => __('app.roleForbidden')], 403);
        }

        $query->with(['maksajumi' => fn ($q) => $persona->loma === 'klients'
            ? $q->select('maksajums_id', 'rezervacija_id', 'summa', 'currency', 'payment_method', 'is_test',
                'statuss', 'stripe_status', 'paid_at', 'created_at', 'refund_status')
                ->with('refunds:maksajums_id,amount_cents,status,requested_at,refunded_at')
            : $q->select('rezervacija_id', 'is_test', 'statuss', 'summa', 'refund_status')]);

        $reservations = $query->get()->each(function (Rezervacija $reservation) use ($persona, $reviewable) {
            $reservation->append('reservation_status');
            $reservation->showDepositStatus();
            $reservation->setAttribute('can_cancel_paid', $reservation->canCancelPaid());
            if ($persona->loma === 'klients') {
                $reservation->setAttribute('calendar_available', $reservation->canExportCalendar());
                $review = $reservation->review;
                $canReview = $reviewable->has($reservation->getKey()) && ! $review?->moderation_hidden_at;
                $reservation->setAttribute('can_review', $canReview);
                $reservation->setRelation('review', $canReview ? $review?->makeHidden('moderation_hidden_at') : null);
            }
            if ($reservation->apmaksas_statuss === 'neapmaksata') {
                $reservation->setAttribute('server_time', now()->toISOString());
            }
            foreach ([$reservation->klients, $reservation->transportlidzeklis?->sniedzejs] as $party) {
                if ($party?->persona?->trashed()) {
                    $party->setAttribute('persona_deleted', true);
                    $party->setRelation('persona', null);
                    $party->makeHidden('persona_id');
                }
            }
            $reservation->transportlidzeklis?->makeHidden(['adrese', 'deposit_cents', 'deposit_terms', 'deductible_cents']);
        });

        // The dashboard and email share the same deduplicated event. Never expose
        // references containing a different customer's reservation number.
        $latest = DB::table('rental_notices')->selectRaw('MAX(id)')->where('persona_id', $persona->getKey())
            ->where('created_at', '>=', now()->subDays(30))->groupBy('rezervacija_id');
        $notices = DB::table('rental_notices')->whereIn('id', $latest)
            ->get(['id', 'event', 'rezervacija_id'])->keyBy('rezervacija_id');
        foreach ($reservations as $booking) {
            if ($notice = $notices->get($booking->getKey())) {
                $booking->setAttribute('rental_notice', [
                    'id' => $notice->id, 'event' => $notice->event, 'message' => __('claims.'.$notice->event),
                ]);
            }
        }

        // Warn both parties without disclosing the other rental or changing its status.
        $upcoming = $reservations->filter(fn ($row) => $row->reservation_status === 'confirmed'
            && ! $row->faktiskais_sakums && $row->beigu_laiks->isFuture());
        if ($upcoming->isNotEmpty()) {
            $delayed = Rezervacija::whereIn('transportlidzeklis_id', $upcoming->pluck('transportlidzeklis_id')->unique())
                ->whereNotNull('faktiskais_sakums')->whereNull('returned_at')->where('beigu_laiks', '<=', now())
                ->pluck('transportlidzeklis_id')->flip();
            foreach ($upcoming as $booking) {
                $booking->setAttribute('return_conflict', $delayed->has($booking->transportlidzeklis_id));
            }
        }

        // Only expose images that are still public, including for historical bookings.
        $publicVehicles = Transportlidzeklis::listed()->withPhotoSummary()
            ->when($persona->loma === 'klients', fn ($query) => $query->with('sniedzejs'))
            ->whereKey($reservations->pluck('transportlidzeklis_id')->unique()->all())->get()->keyBy('transportlidzeklis_id');
        foreach ($reservations as $reservation) {
            if ($persona->loma === 'pakalpojumu_sniedzejs' && $reservation->apmaksas_statuss !== 'apmaksata') {
                $reservation->setRelation('ligums', null);
            }
            $vehicle = $publicVehicles->get($reservation->transportlidzeklis_id);
            if ($vehicle?->isPublished()) {
                $reservation->transportlidzeklis?->setAttribute('primary_photo_url', $vehicle->primaryPhoto?->publicUrl());
                $reservation->transportlidzeklis?->setAttribute('photos_count', $vehicle->photos_count);
            }
            if ($persona->loma !== 'klients' || $reservation->apmaksas_statuss !== 'apmaksata' || $reservation->cancelled_at) {
                continue;
            }
            $location = $vehicle?->sniedzejs?->publicPickupLocation();
            if ($location && $location['address'] !== '') {
                $reservation->setAttribute('pickup_location', $location);
            }
        }

        return response()->json($reservations)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, int $id)
    {
        $client = $this->resolveAuthorizedClient($request);
        if (! $client instanceof Klients) {
            return $client;
        }

        return DB::transaction(function () use ($client, $id) {
            // Wait for a concurrent payment before reporting a terminal state.
            $reservation = $client->rezervacijas()->lockForUpdate()->findOrFail($id);
            if ($reservation->reservation_status === 'expired' && ! $reservation->expired_at) {
                $reservation->expireIfDue();
                $reservation->refresh();
            }

            $reservation->load('maksajumi:rezervacija_id,is_test,refund_status');

            return $this->checkout($reservation);
        }, 3);
    }

    public function calendar(Request $request, int $id)
    {
        $client = $this->resolveAuthorizedClient($request);
        if (! $client instanceof Klients) {
            return $client;
        }

        $reservation = $client->rezervacijas()->findOrFail($id);
        if (! $reservation->canExportCalendar()) {
            return response()->json(['calendar_available' => false], 409)->header('Cache-Control', 'private, no-store');
        }

        $vehicle = $reservation->transportlidzeklis;
        $provider = $vehicle?->sniedzejs;
        $person = $provider?->persona;
        $snapshot = $reservation->transporta_snapshot ?? $vehicle?->only(['marka', 'modelis']) ?? [];
        $location = $provider?->publicPickupLocation() ?? [];

        return response()->json([
            'id' => $reservation->getKey(),
            'vehicle' => trim(($snapshot['marka'] ?? '').' '.($snapshot['modelis'] ?? '')),
            'provider' => trim(($person?->vards ?? '').' '.($person?->uzvards ?? '')),
            'pickup_address' => implode(', ', array_filter([
                $location['address'] ?? '', $location['city'] ?? '', $location['postalCode'] ?? '',
            ], 'strlen')),
            'start' => $reservation->sakuma_laiks->toISOString(),
            'end' => $reservation->beigu_laiks->toISOString(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function checkout(Rezervacija $reservation, int $status = 200)
    {
        $reservation->load([
            'ligums',
            'claim', 'deposit.history', 'deposit.evidence:id,rezervacija_id,mime_type',
            'transportlidzeklis.veids',
            'transportlidzeklis.sniedzejs:sniedzejs_id,persona_id',
            'transportlidzeklis.sniedzejs.persona:persona_id,vards,uzvards',
        ]);
        $vehicle = $reservation->transportlidzeklis;
        $publicVehicle = Transportlidzeklis::listed()->published()->withPhotoSummary()->find($vehicle->getKey());
        $vehicle->setAttribute('primary_photo_url', $publicVehicle?->primaryPhoto?->publicUrl());
        $vehicle->setAttribute('photos_count', $publicVehicle?->photos_count ?? 0);
        $vehicle->makeHidden(['adrese', 'deposit_cents', 'deposit_terms', 'deductible_cents']);
        $reservation->setAttribute('server_time', now()->toISOString());
        $reservation->setAttribute('calendar_available', $reservation->canExportCalendar());
        if ($reservation->expires_at && $reservation->izveides_datums) {
            $reservation->setAttribute('hold_minutes', (int) $reservation->izveides_datums->diffInMinutes($reservation->expires_at));
        }
        $reservation->showDepositStatus();

        return response()->json($reservation->append('reservation_status'), $status)->header('Cache-Control', 'no-store');
    }

    public function quote(Request $request, RentalPricing $pricing)
    {
        return $this->prepareBooking($request, $pricing);
    }

    public function store(Request $request, RentalPricing $pricing, StripePayments $payments)
    {
        $result = $this->prepareBooking($request, $pricing, $payments);
        if (! is_array($result)) {
            return $result;
        }
        // The hold, price and idempotency key are committed before contacting Stripe.
        [$reservation, $payment] = $result;
        if ($payment) {
            try {
                $payments->sync($payment, initializeOnly: true);
            } catch (\Throwable $error) {
                logger()->warning('Stripe setup deferred', ['payment' => $payment->getKey(), 'type' => $error::class]);
            }
        }

        return $this->checkout($reservation, 201);
    }

    private function prepareBooking(Request $request, RentalPricing $pricing, ?StripePayments $payments = null)
    {
        $confirm = $payments !== null;
        $klients = $this->resolveAuthorizedClient($request);
        if (! $klients instanceof Klients) {
            return $klients;
        }
        $instant = ['required', 'string', 'date', 'regex:/^\d{4}-\d\d-\d\d[T ]\d\d:\d\d(?::\d\d(?:\.\d{1,6})?)?(?:Z|[+-]\d\d:\d\d)?$/D'];
        $data = $request->validate([
            'transportlidzeklis_id' => ['required', 'integer',
                \Illuminate\Validation\Rule::exists('transportlidzeklis', 'transportlidzeklis_id')->whereNot('statuss', Transportlidzeklis::DRAFT)],
            'sakuma_laiks' => $instant,
            'beigu_laiks' => $instant,
            'quote_token' => ['sometimes', 'string', 'size:64'],
        ], ['sakuma_laiks.*' => __('rental.time'), 'beigu_laiks.*' => __('rental.time')]);

        $start = $this->parseClientDateTime($data['sakuma_laiks'], $request);
        $end = $this->parseClientDateTime($data['beigu_laiks'], $request);

        return $this->withLockedVehicle($request->user(), $klients, $data['transportlidzeklis_id'],
            function (Transportlidzeklis $transport) use ($klients, $start, $end, $pricing, $data, $confirm, $payments) {
                abort_if($start <= now(), 422, __('app.bookingStartInFuture'));
                abort_if($end <= $start, 422, __('app.bookingEndAfterStart'));
                // The client account lock also serializes requests for different vehicles.
                $pending = $klients->rezervacijas()->pendingPayment()
                    ->when(! $confirm, fn ($q) => $q->where('transportlidzeklis_id', $transport->getKey())
                        ->where('sakuma_laiks', '<', $end)->where('beigu_laiks', '>', $start))
                    ->lockForUpdate()->first(['rezervacija_id']);
                if ($pending) {
                    return response()->json([
                        'message' => __('rental.pending'), 'pending_id' => $pending->getKey(),
                    ], 409)->header('Cache-Control', 'no-store');
                }

                $minutes = config('rental.hold_minutes');
                RentalAvailability::checkStart($start);
                RentalAvailability::check($transport, $start, $end);

                $quote = $pricing->quote($transport, $start, $end);
                $adjacent = $quote['unit'] === 'hour' && $transport->rezervacijas()
                    ->where('klients_id', $klients->getKey())
                    ->where(fn ($q) => $q->where('beigu_laiks', $start)->orWhere('sakuma_laiks', $end))
                    ->blocking()->exists();
                // A captured confirmation cannot recreate a cancelled or expired hold.
                $token = hash_hmac('sha256', json_encode([
                    $klients->getKey(), $transport->getKey(), $start->timestamp, $end->timestamp, $quote, $adjacent,
                    $klients->rezervacijas()->max('rezervacija_id'), $minutes,
                ], JSON_THROW_ON_ERROR), config('app.key'));

                if (! $confirm || ! hash_equals($token, $data['quote_token'] ?? '')) {
                    $result = $quote + ['quote_token' => $token, 'adjacent' => $adjacent, 'hold_minutes' => $minutes];
                    if ($confirm) {
                        $result['message'] = __('rental.changed');
                    }

                    return response()->json($result, $confirm ? 409 : 200)->header('Cache-Control', 'no-store');
                }

                $attempts = $klients->rezervacijas()->where('transportlidzeklis_id', $transport->getKey())
                    ->where('apmaksas_statuss', 'neapmaksata')->whereNotNull('expires_at')
                    ->where('izveides_datums', '>', now()->subHour())->count();
                abort_if($attempts >= config('rental.unpaid_per_vehicle_hour'), 429, __('rental.too_many_holds'));

                $created = now()->startOfSecond();
                $expires = $created->copy()->addMinutes($minutes);
                abort_if($start < $expires, 422, __('rental.lead_time', ['minutes' => $minutes]));
                $reservation = $transport->rezervacijas()->create([
                    'return_required' => true,
                    'klients_id' => $klients->getKey(),
                    'sakuma_laiks' => $start,
                    'beigu_laiks' => $end,
                    'rezervacijas_datums' => $created->toDateString(),
                    'izveides_datums' => $created,
                    'expires_at' => $expires,
                    'kopa_summa' => $quote['total'],
                    'pricing_snapshot' => $quote,
                    'apmaksas_statuss' => 'neapmaksata',
                    'transporta_snapshot' => $transport->bookingSnapshot(),
                ]);

                if ($quote['deposit_cents'] > 0) {
                    $deposit = $reservation->deposit()->create([
                        'amount_cents' => $quote['deposit_cents'], 'terms' => $quote['deposit_terms'],
                        'statuss' => 'awaiting_payment',
                    ]);
                    $deposit->transition('awaiting_payment', amount: $deposit->amount_cents);
                }

                RentalAgreement::issue($reservation, $transport);

                return [$reservation, StripeGateway::configured() ? $payments->prepare($reservation) : null];
            }, newRental: true);
    }

    private function withPendingReservation(Request $request, int $id, bool $paying, Closure $operation)
    {
        $klients = $this->resolveAuthorizedClient($request);
        if (! $klients instanceof Klients) {
            return $klients;
        }

        $reservation = Rezervacija::findOrFail($id);
        abort_unless((int) $reservation->klients_id === (int) $klients->getKey(), 403,
            __($paying ? 'app.bookingPayForbidden' : 'app.bookingCancelForbidden'));

        return $this->withLockedVehicle($request->user(), $klients, $reservation->transportlidzeklis_id,
            function (Transportlidzeklis $transport) use ($id, $klients, $operation) {
                $reservation = $transport->rezervacijas()->where('klients_id', $klients->getKey())->lockForUpdate()->findOrFail($id);
                $status = $reservation->reservation_status;
                abort_if($reservation->apmaksas_statuss === 'apmaksata', 409, __('app.bookingAlreadyPaid'));
                abort_if($status === 'cancelled', 409, __('app.bookingCanceled'));
                abort_if($reservation->maksajumi()->whereNull('is_test')->exists(), 409, __('app.bookingPaymentExists'));
                if ($status === 'expired') {
                    $reservation->expireIfDue();

                    return response()->json(['message' => __('app.bookingPaymentExpired'), 'reservation_status' => $status], 409);
                }

                return $operation($transport, $reservation);
            }, newRental: $paying);
    }

    public function paymentIntent(Request $request, int $id, StripePayments $payments)
    {
        $payment = $this->withPendingReservation($request, $id, true, function ($vehicle, $reservation) use ($payments) {
            RentalAvailability::check($vehicle, $reservation->sakuma_laiks, $reservation->beigu_laiks, $reservation);

            return $payments->prepare($reservation);
        });
        if (! $payment instanceof Maksajums) {
            return $payment;
        }

        try {
            $result = $payments->sync($payment);
        } catch (PaymentInProgress) {
            return response()->json(['status' => 'processing'], 202)->header('Cache-Control', 'no-store');
        } catch (\Throwable $error) {
            // SDK exceptions can contain payment data. Never forward their messages.
            logger()->warning('Stripe synchronization deferred', ['payment' => $payment->getKey(), 'type' => $error::class]);

            return response()->json(['message' => __('payment.unavailable')], 503)->header('Cache-Control', 'no-store');
        }

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function invoice(Request $request, int $id)
    {
        $reservation = Rezervacija::with('transportlidzeklis')->findOrFail($id);
        $persona = $request->user();
        $participant = match ($persona->loma) {
            'klients' => (int) $persona->klients?->getKey() === (int) $reservation->klients_id,
            'pakalpojumu_sniedzejs' => (int) $persona->pakalpojumuSniedzejs?->getKey() === (int) $reservation->transportlidzeklis->sniedzejs_id,
            default => false,
        };
        abort_unless($participant, 404, __('app.invoiceNotFound'));

        $payment = $reservation->maksajumi()->where('statuss', 'apstiprinats')->whereNotNull('rekins')->firstOrFail();
        $data = ReservationInvoice::viewData($reservation, $payment, $persona->loma === 'klients' ? 'client' : 'provider');

        return response()->view('emails.reservation-invoice', $data, 200, [
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="EasyRent-'.$id.'.html"',
        ]);
    }

    public function destroy(Request $request, int $id, StripePayments $payments)
    {
        $response = $this->withPendingReservation($request, $id, false, function (Transportlidzeklis $transport, Rezervacija $reservation) {
            $cancelled = Rezervacija::whereKey($reservation->getKey())->pendingPayment()->update(['cancelled_at' => now()]);
            abort_unless($cancelled === 1, 409, __('app.bookingPaymentExpired'));
            DrosibasNauda::closeUnpaid($reservation->getKey());

            return response()->json(['message' => __('app.bookingCanceled'), 'reservation_status' => 'cancelled']);
        });
        if ($response->isSuccessful() && ($payment = Maksajums::where('rezervacija_id', $id)->where('is_test', true)->first())) {
            try {
                $payments->sync($payment);
            } catch (\Throwable) {
                // sync_after keeps the cancellation retryable when Stripe is unavailable.
                logger()->warning('Stripe cancellation deferred', ['payment' => $payment->getKey()]);
            }
        }

        return $response;
    }

    private function withLockedVehicle(Persona $actor, Klients $client, int $vehicleId, Closure $operation, bool $newRental = false): mixed
    {
        $vehicle = Transportlidzeklis::with('sniedzejs')->findOrFail($vehicleId);

        return DB::transaction(function () use ($actor, $client, $vehicle, $operation, $newRental) {
            $ownerId = $vehicle->sniedzejs->persona_id;
            $accounts = Persona::lockActiveAccounts($client->persona_id, $ownerId);
            $transport = Transportlidzeklis::whereKey($vehicle->getKey())->lockForUpdate()->firstOrFail();
            $account = $accounts[$client->persona_id];
            AccountRestrictions::assertCurrent($actor, $account);
            if ($newRental) {
                AccountRestrictions::assertAllowed($account, Restriction::BOOKING);
                abort_if(AccountRestrictions::block($accounts[$ownerId]), 409, __('app.vehicleUnavailable'));
            } else {
                AccountRestrictions::assertUnblocked($account);
            }

            return $operation($transport);
        }, 3);
    }

    private function resolveAuthorizedClient(Request $request): Klients|\Illuminate\Http\JsonResponse
    {
        $persona = $request->user();

        if (!$persona) {
            return response()->json(['message' => __('app.authenticationRequired')], 401);
        }

        if ($persona->loma !== 'klients') {
            return response()->json(['message' => __('app.clientOnly')], 403);
        }

        $klients = $persona->klients;
        if (!$klients) {
            return response()->json(['message' => __('app.clientMissing')], 403);
        }

        return $klients;
    }

    private function resolveAuthorizedProvider(Request $request): PakalpojumuSniedzejs|\Illuminate\Http\JsonResponse
    {
        $persona = $request->user();

        if (!$persona) {
            return response()->json(['message' => __('app.authenticationRequired')], 401);
        }

        if ($persona->loma !== 'pakalpojumu_sniedzejs') {
            return response()->json(['message' => __('app.providerOnly')], 403);
        }

        $sniedzejs = $persona->pakalpojumuSniedzejs ?? $persona->pakalpojumu_sniedzejs;
        if (!$sniedzejs) {
            return response()->json(['message' => __('app.providerMissing')], 403);
        }

        return $sniedzejs;
    }
}
