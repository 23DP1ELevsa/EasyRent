<?php

namespace App\Payments;

use App\Models\Maksajums;
use App\Support\RentalPricing;
use Stripe\HttpClient\CurlClient;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\StripeClient;

class StripeGateway
{
    private StripeClient $stripe;

    public static function configured(): bool
    {
        $config = config('services.stripe');

        return $config['test_mode'] === true && $config['currency'] === 'eur'
            && preg_match('/^pk_test_[a-zA-Z0-9]+$/D', (string) $config['key'])
            && preg_match('/^sk_test_[a-zA-Z0-9]+$/D', (string) $config['secret'])
            && preg_match('/^whsec_[a-zA-Z0-9]+$/D', (string) $config['webhook_secret']);
    }

    private function client(): StripeClient
    {
        if (! self::configured()) {
            throw new \LogicException('Stripe sandbox unavailable');
        }

        CurlClient::instance()->setConnectTimeout(3)->setTimeout(8);

        return $this->stripe ??= new StripeClient(config('services.stripe.secret'));
    }

    public function create(Maksajums $payment): PaymentIntent
    {
        return $this->client()->paymentIntents->create([
            'amount' => RentalPricing::cents($payment->summa),
            'currency' => 'eur',
            'allowed_payment_method_types' => ['card'],
            'capture_method' => 'manual',
            'metadata' => [
                'rezervacija_id' => (string) $payment->rezervacija_id,
                'transaction' => $payment->tranzakcijas_numurs,
            ],
        ], ['idempotency_key' => 'create-'.$payment->tranzakcijas_numurs]);
    }

    public function retrieve(string $id): PaymentIntent
    {
        return $this->client()->paymentIntents->retrieve($id, ['expand' => ['latest_charge']]);
    }

    public function capture(string $id): PaymentIntent
    {
        return $this->client()->paymentIntents->capture($id, ['expand' => ['latest_charge']],
            ['idempotency_key' => 'capture-'.$id]);
    }

    public function cancel(string $id): PaymentIntent
    {
        return $this->client()->paymentIntents->cancel($id, [], ['idempotency_key' => 'cancel-'.$id]);
    }

    public function refunds(string $id): iterable
    {
        return $this->client()->refunds->all(['payment_intent' => $id, 'limit' => 100])->autoPagingIterator();
    }

    public function refund(string $id, int $cents, string $key, ?string $depositKey = null): Refund
    {
        $params = ['payment_intent' => $id, 'amount' => $cents];
        if ($depositKey !== null) {
            $params['metadata'] = ['deposit_key' => $depositKey];
        }

        return $this->client()->refunds->create($params, ['idempotency_key' => $key]);
    }
}
