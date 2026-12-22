<?php

namespace Tests\Feature;

use App\Handover\Inspection;
use App\Models\NodosanasAkts;
use App\Models\ParakstitsDokuments;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Signing\HandoverDocument;
use App\Support\RentalAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\CreatesRentalAgreement;
use Tests\TestCase;

final class NodosanasAktsTest extends TestCase
{
    use CreatesRentalAgreement, RefreshDatabase;

    private string $path;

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
        $this->stripe();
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

    public function test_rules_and_drafts(): void
    {
        $booking = $this->prepare();
        $this->travelTo($booking->sakuma_laiks->copy()->subMinutes(31));
        $this->edit('save', 0, [])->assertConflict();
        $this->travelTo($booking->sakuma_laiks->copy()->subMinutes(30));
        $this->vehicle->blocks()->create(['sakuma_laiks' => now()->subHour(), 'beigu_laiks' => now()->addMinute()]);
        $this->edit('save', 0, [])->assertConflict();
        $this->travel(2)->minutes();
        $this->edit('save', 0, ['charge' => 10])->assertUnprocessable();
        $this->edit('save', 0, ['fuel' => 101])->assertUnprocessable();
        $this->edit('submit', 0, ['body' => 'ok'])->assertUnprocessable();
        $this->edit('submit', 0, $this->fields, false)->assertUnprocessable();
        $this->edit('save', 0, ['km' => 0])->assertOk()->assertJsonPath('status', 'draft');
        $this->getJson($this->path)->assertJsonPath('inspection.owner.km', 0);
        $this->edit('submit', 0, $this->fields)->assertConflict();
        Sanctum::actingAs($this->client);
        $this->getJson($this->path)->assertJsonMissingPath('inspection');
        $this->edit('submit', 1, $this->fields)->assertConflict();
        $this->edit('approve', 1, [])->assertConflict();
        Sanctum::actingAs($this->owner);
        $this->edit('submit', 1, $this->fields)->assertJsonPath('status', 'review');
        $this->getJson("$this->path/review")->assertConflict();
        Sanctum::actingAs($this->client);
        $this->edit('approve', 2, [], false)->assertUnprocessable();
        $this->edit('approve', 2, ['km' => 1])->assertUnprocessable();
        $this->postJson($this->path, ['action' => 'reject', 'revision' => 2])->assertUnprocessable();
        $this->postJson($this->path, ['action' => 'reject', 'revision' => 2, 'reason' => 'Spogulis'])
            ->assertJsonPath('history.0.reason', 'Spogulis')->assertJsonPath('status', 'corrections');
        Sanctum::actingAs($this->owner);
        $this->edit('submit', 3, $this->fields)->assertOk();
        Sanctum::actingAs($this->client);
        $booking->forceFill(['cancelled_at' => now()])->save();
        $this->edit('approve', 4, [])->assertConflict();
        $booking->forceFill(['cancelled_at' => null])->save();
        $this->travelTo($booking->beigu_laiks);
        $this->edit('approve', 4, [])->assertConflict();
        $this->assertDatabaseCount('nodosanas_akts', 1);
    }

    public function test_versions_invalidate_sessions_and_first_signature_and_completion_is_atomic(): void
    {
        $booking = $this->prepare();
        $this->edit('submit', 0, $this->fields)->assertOk();
        Sanctum::actingAs($this->client);
        $this->edit('approve', 1, ['notes' => 'Piekrītu'])->assertOk();
        $old = $this->getJson("$this->path/versions/1/pdf")->assertOk()->getContent();
        $this->postJson($this->begin($this->path, 'review'), ['action' => 'confirm'])->assertOk();
        Sanctum::actingAs($this->owner);
        $session = $this->begin($this->path, 'review');
        $this->postJson($this->path, ['action' => 'revise', 'reason' => 'Degviela', 'revision' => 2])
            ->assertOk()->assertJsonPath('version', 2);
        $this->assertDatabaseHas('parakstisanas_sesija', ['sesija_id' => basename($session), 'statuss' => 'cancelled']);
        $this->edit('submit', 3, ['fuel' => 20] + $this->fields)->assertOk();
        Sanctum::actingAs($this->client);
        $this->edit('approve', 4, [])->assertJsonCount(2, 'versions')
            ->assertJsonPath('previous.1.0.status', 'cancelled')
            ->assertJsonPath('previous.1.1.status', 'signed');
        $this->getJson("$this->path/paraksti")->assertJsonPath('count', 0);
        $this->postJson($this->begin($this->path, 'review'), ['action' => 'confirm'])->assertJsonPath('count', 1);
        Sanctum::actingAs($this->owner);
        $this->postJson($session, ['action' => 'confirm'])->assertNotFound();
        $this->assertSame($old, $this->getJson("$this->path/versions/1/pdf")->getContent());
        $session = $this->begin($this->path, 'review', 'eid');
        foreach (['connect', 'check'] as $action) {
            $this->postJson($session, compact('action'))->assertOk();
        }
        $event = 'eloquent.creating: '.ParakstitsDokuments::class;
        Event::listen($event, fn () => throw new \RuntimeException('Storage offline'));
        $this->postJson($session, ['action' => 'confirm'])->assertServerError();
        $this->assertNull($booking->fresh()->faktiskais_sakums);
        Event::forget($event);
        $this->postJson($session, ['action' => 'confirm'])->assertOk()->assertJsonPath('count', 2);
        $this->assertTrue($booking->fresh()->faktiskais_sakums->eq(now()));
        $this->assertSame($booking->kopa_summa, $booking->fresh()->kopa_summa);
        $this->assertTrue($booking->fresh()->beigu_laiks->eq($booking->beigu_laiks));
        $this->assertTrue($booking->fresh()->sakuma_laiks->eq($booking->sakuma_laiks));
        $this->assertSame('apmaksata', $booking->fresh()->apmaksas_statuss);
        $this->assertTrue(RentalAvailability::overlapping($this->vehicle->rezervacijas(), now(), now()->addMinute())->blocking()->exists());
        $this->edit('save', 6, [])->assertConflict();
        $this->getJson($this->path)->assertJsonPath('actual', '16/12/26 14:45')->assertJsonPath('status', 'completed');
        $this->getJson("$this->path/paraksti/pdf")->assertOk();
        DB::table('nodosanas_versija')->update(['pdf_sha256' => str_repeat('0', 64)]);
        $this->getJson("$this->path/paraksti/pdf")->assertConflict();
    }

    public function test_evidence_and_pdf(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('Enable ext-gd for photo tests.');
        }
        $this->prepare();
        $upload = fn ($revision, $extra = []) => $this->postJson($this->path, $extra + [
            'action' => 'upload', 'revision' => $revision, 'category' => 'damage', 'description' => 'Skrāpējums',
            'location' => 'Kreisā puse', 'file' => UploadedFile::fake()->image('photo.png', 800, 600),
        ]);
        $upload(0, ['file' => UploadedFile::fake()->createWithContent('fake.png', 'fake')])->assertUnprocessable();
        $upload(0, ['file' => UploadedFile::fake()->image('large.jpg')->size(2049)])->assertUnprocessable();
        $upload(0, ['location' => ''])->assertUnprocessable();
        $upload(0, ['category' => 'hull'])->assertUnprocessable();
        $id = $upload(0)->assertOk()->json('inspection.photos.0.id');
        $next = $upload(1, ['id' => $id])->assertJsonCount(1, 'inspection.photos')->json('inspection.photos.0.id');
        $this->getJson("$this->path/foto/$id")->assertNotFound();
        $this->postJson($this->path, ['action' => 'remove', 'revision' => 2, 'id' => $next])->assertJsonCount(0, 'inspection.photos');
        $photo = $upload(3)->assertOk()->json('inspection.photos.0');
        $url = "$this->path/foto/".$photo['id'];
        $bytes = $this->getJson($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
        $this->assertSame($photo['sha256'], hash('sha256', $bytes));
        $this->assertStringNotContainsString($bytes, DB::table('nodosanas_foto')->value('saturs'));
        $this->edit('submit', 4, $this->fields)->assertOk();
        Sanctum::actingAs($this->client);
        $this->postJson($this->path, ['action' => 'remove', 'revision' => 5, 'id' => $photo['id']])->assertNotFound();
        $upload(5, ['location' => 'Spogulis'])->assertJsonCount(2, 'inspection.photos');
        $this->edit('approve', 6, ['damage' => 'Spogulis', 'notes' => str_repeat('Piezīmes ', 200)])->assertOk();
        $this->postJson($this->begin($this->path, 'review'), ['action' => 'confirm'])->assertOk();
        Sanctum::actingAs($this->owner);
        $this->postJson($this->begin($this->path, 'review'), ['action' => 'confirm'])->assertOk();
        $pdf = $this->getJson("$this->path/paraksti/pdf")->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('/Image', $pdf);
        $this->assertSame(1, NodosanasAkts::count());
        $this->assertSame(1, DB::table('dokumenta_paraksts')->where('dokumenta_tips', HandoverDocument::TYPE)->distinct()->count('sha256'));
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        foreach ([$this->path, $url, "$this->path/paraksti", "$this->path/paraksti/pdf", "$this->path/versions/1/pdf"] as $path) {
            $this->getJson($path)->assertNotFound();
        }
        Sanctum::actingAs($this->client);
        DB::table('nodosanas_foto')->update(['sha256' => str_repeat('a', 64)]);
        $this->getJson($url)->assertConflict();
        $this->getJson("$this->path/paraksti/pdf")->assertConflict();
    }

    public function test_vehicle_specific_fields(): void
    {
        $bike = Inspection::schema(['veids' => 'Velosipēds']);
        $this->assertSame([], $bike['readings']);
        $this->assertNotContains('interior', $bike['categories']);
        $this->assertSame(['charge'], Inspection::schema(['veids' => 'Skrejritenis', 'degvielas_veids' => 'Elektro'])['readings']);
        $this->assertContains('helmet', Inspection::schema(['veids' => 'Motocikls'])['equipment']);
        $this->assertNotContains('wheels', Inspection::schema(['veids' => 'Laiva'])['conditions']);
    }

    public function test_on_time_handover_uses_contract_data_and_retains_archived_photos(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('Enable ext-gd for photo tests.');
        }
        $booking = $this->prepare();
        config(['signing.early_minutes' => 0]);
        $this->edit('submit', 0, $this->fields)->assertConflict();
        $this->travelTo($booking->sakuma_laiks);
        $this->vehicle->update(['degvielas_veids' => 'Elektro', 'marka' => 'New brand']);
        $this->getJson($this->path)->assertJsonPath('vehicle.marka', 'Test')
            ->assertJsonPath('schema.readings', ['km', 'fuel'])->assertJsonPath('early', false);
        $photo = $this->postJson($this->path, [
            'action' => 'upload', 'category' => 'front', 'file' => UploadedFile::fake()->image('photo.jpeg', 600, 900),
            'revision' => 0,
        ])->assertOk()->json('inspection.photos.0');
        unset($this->fields['km'], $this->fields['fuel']);
        $this->edit('submit', 1, $this->fields, false)->assertOk();
        Sanctum::actingAs($this->client);
        $this->edit('approve', 2, [], false)->assertOk();
        $pdf = $this->getJson("$this->path/versions/1/pdf")->assertOk()->getContent();
        $proof = $this->getJson("$this->path/review")->assertOk()->json('review.token');
        $this->postJson($this->path, ['action' => 'revise', 'reason' => 'Photo', 'revision' => 3])->assertOk();
        Sanctum::actingAs($this->owner);
        $this->postJson($this->path, ['action' => 'remove', 'id' => $photo['id'], 'revision' => 4])
            ->assertOk()->assertJsonCount(0, 'inspection.photos');
        $this->assertDatabaseCount('nodosanas_foto', 1);
        $this->edit('submit', 5, $this->fields, false)->assertOk();
        Sanctum::actingAs($this->client);
        $this->edit('approve', 6, [], false)->assertOk();
        $this->postJson("$this->path/paraksti/sessions", ['review' => $proof, 'method' => 'smart_id', 'consent' => true])->assertConflict();
        $this->assertSame($pdf, $this->getJson("$this->path/versions/1/pdf")->assertOk()->getContent());
        $this->getJson("$this->path/foto/".$photo['id'])->assertNotFound();
        $this->getJson("$this->path/paraksti/pdf")->assertNotFound();
        $this->travel(15)->minutes();
        foreach ([$this->owner, $this->client] as $actor) {
            Sanctum::actingAs($actor);
            $this->postJson($this->begin($this->path, 'review'), ['action' => 'confirm'])->assertOk();
        }
        $this->assertTrue($booking->fresh()->faktiskais_sakums->eq(now()));
        config(['signing.mode' => 'off']);
        $this->travel(5)->days();
        $this->getJson("$this->path/paraksti/pdf")->assertOk();
        $this->getJson($this->path)->assertJsonPath('available', false)->assertJsonPath('status', 'completed');
    }
}
