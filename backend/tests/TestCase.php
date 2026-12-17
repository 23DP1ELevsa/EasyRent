<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function stripe(bool $authorized = true): \Tests\Fixtures\StripeTransport
    {
        $transport = new \Tests\Fixtures\StripeTransport($authorized);
        $this->beforeApplicationDestroyed(fn () => \Stripe\ApiRequestor::setHttpClient(null));

        return $transport;
    }

    protected function quoted(array $period, array $headers = []): array
    {
        $quote = $this->postJson('/api/rezervacijas/quote', $period, $headers)->assertOk();

        return $period + ['quote_token' => $quote->json('quote_token')];
    }
}
