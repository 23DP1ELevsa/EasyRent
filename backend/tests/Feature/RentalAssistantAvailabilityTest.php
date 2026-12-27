<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RentalAssistantAvailabilityTest extends TestCase
{
    public function test_disabling_the_assistant_blocks_both_api_actions_even_with_a_key(): void
    {
        config(['openai.enabled' => false, 'openai.api_key' => 'fixture-key']);
        Http::fake();

        $this->getJson('/api/rental-assistant/status')->assertOk()->assertExactJson(['enabled' => false]);
        $this->postJson('/api/rental-assistant', ['action' => 'message', 'message' => 'Car in Riga'])
            ->assertServiceUnavailable()->assertExactJson(['code' => 'disabled']);
        $this->postJson('/api/rental-assistant', ['action' => 'search', 'conversation' => 'previous-conversation'])
            ->assertServiceUnavailable()->assertExactJson(['code' => 'disabled']);

        Http::assertNothingSent();
    }

    public function test_the_assistant_requires_a_key_and_can_be_reenabled_in_configuration(): void
    {
        config(['openai.enabled' => true, 'openai.api_key' => '', 'openai.model' => 'fixture-model']);
        Http::fake();

        $this->getJson('/api/health')->assertOk();
        $this->getJson('/api/rental-assistant/status')->assertOk()->assertExactJson(['enabled' => false]);
        $this->postJson('/api/rental-assistant', ['action' => 'message', 'message' => 'Car in Riga'])
            ->assertServiceUnavailable()->assertExactJson(['code' => 'disabled']);

        config(['openai.api_key' => 'fixture-key']);

        $this->getJson('/api/rental-assistant/status')->assertOk()->assertExactJson(['enabled' => true]);
        $this->postJson('/api/rental-assistant', ['action' => 'message'])->assertUnprocessable();
        Http::assertNothingSent();
    }
}
