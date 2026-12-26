<?php

namespace App\Http\Controllers;

use App\Models\Maksajums;
use App\Payments\StripeGateway;
use App\Payments\StripePayments;
use App\Support\RentalPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\PaymentIntent;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\Response;

class StripeWebhookController extends Controller
{
    private const EVENTS = [
        'payment_intent.created', 'payment_intent.amount_capturable_updated', 'payment_intent.processing',
        'payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.canceled',
        'charge.refunded', 'refund.created', 'refund.updated', 'refund.failed',
    ];

    public function __invoke(Request $request, StripePayments $payments): Response
    {
        if (! StripeGateway::configured()) {
            return response('', 503);
        }
        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'),
                config('services.stripe.webhook_secret'));
            $object = $event->data->object;
            if ($event->livemode !== false || ($object->livemode ?? false) !== false || ! $event->id) {
                return response('', 400);
            }
        } catch (\Throwable) {
            return response('', 400);
        }

        if (! in_array($event->type, self::EVENTS, true)
            || DB::table('stripe_events')->where('event_id', $event->id)->exists()) {
            return response()->noContent();
        }
        $intentEvent = str_starts_with($event->type, 'payment_intent.');
        $id = $intentEvent ? $object->id : $object->payment_intent;
        if (! is_string($id) || ! str_starts_with($id, 'pi_')) {
            return response()->noContent();
        }
        $payment = Maksajums::where('stripe_intent_id', $id)->where('is_test', true)->first();
        $transaction = $intentEvent ? ($object->metadata->transaction ?? null) : null;
        if (! $payment && is_string($transaction) && strlen($transaction) <= 64) {
            // A signed event can arrive before the create response, or be its only surviving copy.
            $payment = Maksajums::where('tranzakcijas_numurs', $transaction)->where('is_test', true)->first();
        }
        if (! $payment) {
            return response()->noContent();
        }

        try {
            if ($intentEvent) {
                if (! $object instanceof PaymentIntent) {
                    return response('', 400);
                }
                $payments->verify($payment, $object, snapshot: true);
                if (! $payment->stripe_intent_id) {
                    Maksajums::whereKey($payment->getKey())->whereNull('stripe_intent_id')
                        ->update(['stripe_intent_id' => $id, 'sync_after' => now()]);
                }
            } else {
                $total = RentalPricing::cents($payment->summa);
                $chargeEvent = $event->type === 'charge.refunded';
                $charge = $chargeEvent ? $object->id : $object->charge;
                if ($object->currency !== 'eur' || ! is_int($object->amount)
                    || $object->amount < 1 || $object->amount > $total
                    || ($chargeEvent && ($object->livemode !== false || $object->amount !== $total))
                    || ($payment->stripe_charge_id && $charge !== $payment->stripe_charge_id)) {
                    return response('', 400);
                }
            }

            // Ignore the snapshot's status. Only a fresh API read can advance the booking.
            $payments->sync($payment, readRefunds: ! $intentEvent);
            DB::table('stripe_events')->insertOrIgnore([
                'event_id' => $event->id, 'type' => $event->type,
                'maksajums_id' => $payment->getKey(), 'processed_at' => now(),
            ]);

            return response()->noContent();
        } catch (\UnexpectedValueException) {
            return response('', 400);
        } catch (\Throwable $error) {
            logger()->warning('Stripe webhook deferred', ['event' => $event->id, 'type' => $error::class]);

            return response('', 503);
        }
    }
}
