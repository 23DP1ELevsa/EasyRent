<?php

namespace Tests\Fixtures;

use App\Models\Rezervacija;
use Laravel\Sanctum\Sanctum;

trait CreatesHandover
{
    use CreatesRentalAgreement;

    private string $path;
    private StripeTransport $transport;

    private array $fields = [
        'location' => 'Brīvības iela 20, Rīga', 'km' => 135002, 'fuel' => 0,
        'body' => 'Skrāpējums', 'interior' => 'Tīrs', 'wheels' => 'Labā stāvoklī', 'cleanliness' => 'Tīrs',
        'damage' => 'Kreisās durvis', 'faults' => 'Nav', 'notes' => 'Pārbaudīts kopā.',
        'keys' => 2, 'documents' => 'yes', 'firstAid' => 'yes', 'extinguisher' => 'no',
        'triangle' => 'yes', 'extras' => ['Bērnu sēdeklis'],
    ];

    private function begin(string $base, string $review, string $method = 'smart_id'): string
    {
        $path = "$base/paraksti/sessions";
        $proof = $this->getJson("$base/$review")->assertOk()->json('review.token');
        $session = $this->postJson($path, ['method' => $method, 'consent' => true, 'review' => $proof])
            ->assertOk()->json('session.id');

        return "$path/$session";
    }

    private function prepare(): Rezervacija
    {
        config(['signing.mode' => 'demo', 'signing.early_minutes' => 30]);
        $this->transport = $this->stripe();
        $this->vehicle->update(['degvielas_veids' => 'Benzīns']);
        $base = $this->book();
        $this->path = "$base/nodosana";
        $this->edit('save', 0, [])->assertConflict();
        $this->postJson("$base/payment-intent")->assertOk();
        $booking = Rezervacija::sole();
        $this->travelTo($booking->sakuma_laiks->copy()->subMinutes(20));
        foreach ([$this->client, $this->owner] as $user) {
            Sanctum::actingAs($user);
            $this->edit('save', 0, [])->assertConflict();
            $this->postJson($this->begin("$base/ligums", 'lv'), ['action' => 'confirm'])->assertOk();
        }

        return $booking;
    }

    private function edit(string $action, int $revision, array $fields, bool $early = true)
    {
        $input = compact('action', 'revision', 'fields');

        return $this->postJson($this->path, $action === 'save' ? $input : $input + compact('early'));
    }
}
