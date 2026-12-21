<?php

namespace Tests\Fixtures;

use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/** Simulate only the remote HTTP boundary. SDK serialization and signature checks are real. */
class StripeTransport implements ClientInterface
{
    public array $intent = [];

    public array $refunds = [];

    public array $requests = [];

    public ?\Closure $afterCapture = null;

    public bool $offline = false;

    public bool $loseRefundResponse = false;

    public bool $rejectRefund = false;

    public function __construct(private bool $authorized = false)
    {
        config([
            'services.stripe.key' => 'pk_test_'.bin2hex(random_bytes(5)),
            'services.stripe.secret' => 'sk_test_'.bin2hex(random_bytes(5)),
            'services.stripe.webhook_secret' => 'whsec_'.bin2hex(random_bytes(10)),
            'services.stripe.test_mode' => true,
            'services.stripe.currency' => 'eur',
        ]);
        ApiRequestor::setHttpClient($this);
    }

    public function authorize(?string $wallet = null): void
    {
        $this->intent['status'] = 'requires_capture';
        $this->intent['amount_capturable'] = $this->intent['amount'];
        $this->intent['latest_charge'] = [
            'id' => str_replace('pi_', 'ch_', $this->intent['id']), 'object' => 'charge', 'livemode' => false,
            'payment_intent' => $this->intent['id'], 'amount' => $this->intent['amount'], 'currency' => 'eur',
            'amount_refunded' => 0, 'captured' => false,
            'payment_method_details' => ['type' => 'card', 'card' => ['wallet' => $wallet ? ['type' => $wallet] : null]],
        ];
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = [$method, $path, $params, array_values(preg_grep('/^Idempotency-Key:/i', $headers))];
        if ($this->offline) {
            throw new \RuntimeException('Simulated outage');
        }
        if ($path === '/v1/payment_intents') {
            $id = 'pi_'.bin2hex(random_bytes(6));
            $this->intent = $params + [
                'id' => $id, 'object' => 'payment_intent', 'livemode' => false, 'status' => 'requires_payment_method',
                'client_secret' => $id.'_secret_fixture', 'latest_charge' => null, 'last_payment_error' => null,
            ];
            if ($this->authorized) {
                $this->authorize();
            }
        } elseif (str_ends_with($path, '/capture')) {
            $this->intent['status'] = 'succeeded';
            $this->intent['amount_received'] = $this->intent['amount'];
            $this->intent['latest_charge']['captured'] = true;
            $this->intent['latest_charge']['amount_captured'] = $this->intent['amount'];
            if ($this->afterCapture) {
                ($this->afterCapture)();
            }
        } elseif (str_ends_with($path, '/cancel')) {
            $this->intent['status'] = 'canceled';
        } elseif ($path === '/v1/refunds') {
            if ($method === 'get') {
                return [json_encode(['object' => 'list', 'data' => $this->refunds, 'has_more' => false]), 200, []];
            }
            if ($this->rejectRefund) {
                return [json_encode(['error' => ['type' => 'invalid_request_error', 'message' => 'Rejected refund']]), 400, []];
            }
            $refund = $params + ['id' => 're_'.count($this->refunds), 'object' => 'refund', 'currency' => 'eur',
                'status' => 'succeeded', 'created' => time(), 'charge' => $this->intent['latest_charge']['id']];
            $this->refunds[] = $refund;
            $this->intent['latest_charge']['amount_refunded'] += $refund['amount'];

            if ($this->loseRefundResponse) {
                throw new \RuntimeException('Lost refund response');
            }

            return [json_encode($refund), 200, []];
        }

        return [json_encode($this->intent, JSON_THROW_ON_ERROR), 200, []];
    }
}
