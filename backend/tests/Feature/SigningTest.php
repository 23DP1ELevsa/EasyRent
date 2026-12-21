<?php

namespace Tests\Feature;

use App\Mail\SigningMail;
use App\Models\DokumentaParaksts;
use App\Models\ParakstisanasSesija;
use App\Models\ParakstitsDokuments;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Signing\RentalDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\CreatesRentalAgreement;
use Tests\TestCase;

final class SigningTest extends TestCase
{
    use CreatesRentalAgreement, RefreshDatabase;

    private string $path;

    private function paid(): void
    {
        config(['signing.mode' => 'demo']);
        $this->stripe();
        $booking = $this->book();
        $this->path = $booking.'/ligums';
        $this->postJson($booking.'/payment-intent')->assertOk()->assertJsonPath('status', 'succeeded');
        Mail::assertSent(SigningMail::class, 2);
    }

    private function input(string $method = 'smart_id'): array
    {
        $review = $this->getJson("$this->path/lv")->assertOk()->json('review.token');
        $this->assertNotEmpty($review);

        return ['review' => $review, 'method' => $method, 'consent' => true];
    }

    private function start(string $method = 'smart_id'): string
    {
        $path = "$this->path/paraksti/sessions";
        $session = $this->postJson($path, $this->input($method))->assertOk()->json('session');
        $this->assertMatchesRegularExpression($method === 'eid' ? '/^DEMO-[A-F0-9]{8}$/' : '/^\d{4}$/', $session['challenge']);

        return $path.'/'.$session['id'];
    }

    public static function orders(): array
    {
        return [['client', 'owner', 'iznomatajs'], ['owner', 'client', 'nomnieks']];
    }

    public function test_private_signing_endpoints_require_login(): void
    {
        config(['signing.mode' => 'demo']);
        $url = '/api/rezervacijas/1/ligums/paraksti';
        $this->getJson($url)->assertUnauthorized();
        $this->getJson("$url/pdf")->assertUnauthorized();
        $this->postJson("$url/sessions", [])->assertUnauthorized();
    }

    public function test_each_retry_requires_review_and_expired_codes_are_removed(): void
    {
        $this->paid();
        $url = "$this->path/paraksti";
        $payload = $this->input();
        $id = $this->postJson("$url/sessions", $payload)->assertOk()->json('session.id');
        $this->travel(121)->seconds();
        $this->getJson($url)->assertJsonPath('parties.nomnieks', 'expired')->assertJsonPath('session', null);
        $this->assertSame(1, ParakstisanasSesija::expireDue());
        $this->assertDatabaseHas('parakstisanas_sesija', ['sesija_id' => $id, 'statuss' => 'expired', 'kods' => null]);
        $this->postJson("$url/sessions", $payload)->assertConflict();
        $this->postJson("$url/sessions/$id", ['action' => 'confirm'])->assertConflict();
        $stale = $this->input();
        $this->travel(31)->minutes();
        $this->postJson("$url/sessions", $stale)->assertConflict();
        $this->client->update(['uzvards' => '']);
        $this->getJson($url)->assertJsonPath('can_sign', false)->assertJsonPath('name_required', true);
        $this->getJson("$this->path/lv")->assertJsonPath('review', null);
        $this->client->update(['uzvards' => 'Тестова']);
        $this->postJson($this->start(), ['action' => 'confirm'])->assertOk();
    }

    public function test_final_archive_failure_rolls_back_confirmation_and_can_be_retried(): void
    {
        $this->paid();
        $this->postJson($this->start(), ['action' => 'confirm'])->assertOk();
        Sanctum::actingAs($this->owner);
        $session = $this->start();
        $event = 'eloquent.creating: '.ParakstitsDokuments::class;
        Event::listen($event, fn () => throw new \RuntimeException('Storage unavailable'));
        $this->postJson($session, ['action' => 'confirm'])->assertServerError();
        $this->assertDatabaseCount('dokumenta_paraksts', 1);
        $this->assertDatabaseCount('parakstits_dokuments', 0);
        Mail::assertSent(SigningMail::class, 3);
        Event::forget($event);
        $this->postJson($session, ['action' => 'confirm'])->assertJsonPath('status', 'completed');
        $this->assertDatabaseCount('parakstits_dokuments', 1);
    }

    #[DataProvider('orders')]
    public function test_both_orders_and_the_immutable_pdf(string $first, string $second, string $waiting): void
    {
        $this->paid();
        $url = "$this->path/paraksti";
        $this->getJson($url)->assertJsonPath('status', 'unsigned')->assertJsonPath('count', 0);
        $this->getJson("$this->path/en")->assertJsonPath('review', null);
        $this->getJson("$this->path/ru")->assertJsonPath('review', null);
        $original = $this->getJson("$this->path/lv/pdf")->assertOk()->getContent();
        Sanctum::actingAs($this->$first);
        $smart = $this->start();
        $this->postJson("$url/sessions", $this->input())->assertConflict();
        $this->postJson($smart, ['action' => 'confirm', 'success' => true])->assertUnprocessable();
        $this->postJson($smart, ['action' => 'confirm'])->assertOk()
            ->assertJsonPath('status', 'waiting_'.$waiting)->assertJsonPath('count', 1)->assertJsonPath('can_sign', false);
        $this->getJson("$url/pdf")->assertNotFound();
        $this->postJson($smart, ['action' => 'confirm'])->assertConflict();
        $this->postJson("$url/sessions", $this->input())->assertConflict();
        Mail::assertSent(SigningMail::class, fn ($mail) => $mail->event === 'signed' && $mail->hasTo($this->$second->epasts));
        $document = RentalDocument::load(Rezervacija::sole()->getKey());
        $this->assertFalse($document->readyForHandover());

        Sanctum::actingAs($this->$second);
        $eid = $this->start('eid');
        $this->postJson($eid, ['action' => 'confirm'])->assertConflict();
        $this->postJson($eid, ['action' => 'check'])->assertConflict();
        $this->postJson($eid, ['action' => 'connect'])->assertJsonPath('session.step', 'connected');
        $this->postJson($eid, ['action' => 'check'])->assertJsonPath('session.step', 'ready');
        $this->postJson($eid, ['action' => 'confirm'])->assertOk()->assertJsonPath('status', 'completed')
            ->assertJsonPath('count', 2)->assertJsonPath('session', null)->assertJsonCount(2, 'history');
        $this->assertTrue($document->readyForHandover());
        Mail::assertSent(SigningMail::class, 5);
        $this->assertDatabaseCount('dokumenta_paraksts', 2);
        $this->assertDatabaseCount('parakstits_dokuments', 1);
        $this->assertSame([hash('sha256', $original)], DokumentaParaksts::distinct()->pluck('sha256')->all());
        $this->assertSame(2, DokumentaParaksts::distinct()->count('operacija_id'));
        $this->client->update(['vards' => 'Changed']);
        $pdf = $this->getJson("$url/pdf")->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertNotSame($original, $pdf);
        $this->assertStringNotContainsString('%PDF-', DB::table('parakstits_dokuments')->value('saturs'));
        $this->assertSame($original, $this->getJson("$this->path/lv/pdf")->getContent());
        config(['signing.mode' => 'off']);
        Sanctum::actingAs($this->$first);
        $this->assertSame($pdf, $this->getJson("$url/pdf")->assertOk()
            ->assertHeader('X-Content-SHA256', hash('sha256', $pdf))->getContent());
        $this->getJson($url)->assertJsonPath('signatures.nomnieks.name', 'Ирина Тестова')
            ->assertJsonPath('final_sha256', hash('sha256', $pdf))->assertJsonPath('can_sign', false);
        $this->getJson('/api/rezervacijas')->assertJsonPath('0.ligums.signing', true);
        $other = Persona::forceCreate(['loma' => 'klients', 'epasts' => 'other@example.test', 'email_verified_at' => now()]);
        Sanctum::actingAs($other);
        $this->getJson("$url/pdf")->assertNotFound();
        $this->getJson($url)->assertNotFound();
        Sanctum::actingAs($this->$first);
        DB::table('parakstits_dokuments')->update(['pdf_sha256' => str_repeat('0', 64)]);
        $this->getJson("$url/pdf")->assertConflict();
    }

    public function test_rejection_retry_expiry_cancel_and_errors_do_not_affect_payment_or_identity(): void
    {
        $this->paid();
        config(['identity.mode' => 'demo']);
        $identity = $this->postJson('/api/profile/identity/sessions', ['method' => 'smart_id'])->json('session_id');
        $this->postJson("/api/profile/identity/sessions/$identity/decision", ['action' => 'confirm'])->assertOk();
        $url = "$this->path/paraksti";
        $this->getJson($url)->assertJsonPath('count', 0);
        $request = $this->start();
        $this->postJson($request, ['action' => 'reject'])->assertOk()->assertJsonPath('status', 'rejected')
            ->assertJsonPath('parties.nomnieks', 'rejected')->assertJsonPath('can_sign', true);
        Mail::assertSent(SigningMail::class, function (SigningMail $mail) {
            if ($mail->event !== 'rejected' || ! $mail->hasTo($this->owner->epasts)) {
                return false;
            }
            $mail->assertSeeInText('/profile?section=reservations&booking='.$mail->booking, false);

            return true;
        });
        $this->postJson($request, ['action' => 'confirm'])->assertConflict();
        $this->postJson($this->start('eid'), ['action' => 'simulate_error'])->assertJsonPath('parties.nomnieks', 'failed');
        $this->postJson($this->start(), ['action' => 'cancel'])->assertJsonPath('parties.nomnieks', 'cancelled');
        $expired = $this->start('eid');
        $this->travel(121)->seconds();
        $this->postJson($expired, ['action' => 'confirm'])->assertConflict();
        $this->getJson($url)->assertJsonPath('parties.nomnieks', 'expired')->assertJsonPath('session', null);
        $this->postJson($this->start(), ['action' => 'confirm'])->assertOk()->assertJsonCount(5, 'history');
        $this->getJson('/api/profile/identity')->assertJsonPath('status', 'verified');
        $this->assertDatabaseHas('drosibas_nauda', ['statuss' => 'paid', 'retained_cents' => 0]);
        $this->assertDatabaseHas('rezervacija', ['apmaksas_statuss' => 'apmaksata', 'cancelled_at' => null]);
        $this->assertDatabaseCount('stripe_refunds', 0);
        $this->assertDatabaseCount('dokumenta_paraksts', 1);
        $this->assertSame(0, DB::table('parakstisanas_sesija')->whereNotNull('kods')->count());
    }

    public function test_review_consent_bindings_and_authorization(): void
    {
        $this->paid();
        $url = "$this->path/paraksti";
        $input = $this->input();
        $this->postJson("$url/sessions", ['consent' => false] + $input)->assertUnprocessable();
        $this->postJson("$url/sessions", ['review' => 'forged'] + $input)->assertConflict();
        $this->postJson("$url/sessions", $input + ['persona_id' => 1])->assertUnprocessable();
        $request = $this->start();
        Sanctum::actingAs($this->owner);
        $this->getJson($url)->assertOk()->assertJsonPath('session', null)->assertJsonMissingPath('history.0.challenge');
        $this->postJson("$url/sessions", $input)->assertConflict();
        $this->postJson($request, ['action' => 'confirm'])->assertNotFound();
        foreach (['klients', 'pakalpojumu_sniedzejs', 'administrators'] as $role) {
            Sanctum::actingAs(Persona::forceCreate(['loma' => $role, 'epasts' => "$role@example.test", 'email_verified_at' => now()]));
            $this->getJson($url)->assertStatus($role === 'administrators' ? 200 : 404);
            $this->postJson("$url/sessions", $input)->assertForbidden();
            $this->postJson($request, ['action' => 'confirm'])->assertForbidden();
            $this->getJson("$this->path/lv")->assertStatus($role === 'administrators' ? 200 : 404);
            $this->getJson("$url/pdf")->assertNotFound();
        }
        Sanctum::actingAs($this->client);
        config(['signing.mode' => 'off']);
        $this->postJson($request, ['action' => 'confirm'])->assertNotFound();
        $this->postJson("$url/sessions", $input)->assertNotFound();
        $this->getJson("$this->path/lv")->assertJsonPath('review', null);
        config(['signing.mode' => 'demo']);
        DB::table('nomas_ligums')->update(['versija' => 'changed']);
        $this->postJson($request, ['action' => 'confirm'])->assertConflict();
        DB::table('nomas_ligums')->update(['versija' => '1.0']);
        DB::table('nomas_liguma_pdf')->update(['sha256' => str_repeat('1', 64)]);
        $this->postJson($request, ['action' => 'confirm'])->assertConflict();
        $this->assertDatabaseCount('dokumenta_paraksts', 0);
    }

    public function test_unpaid_cancelled_and_expired_reservations_cannot_be_signed(): void
    {
        config(['signing.mode' => 'demo']);
        $this->stripe();
        $booking = $this->book();
        $this->path = $booking.'/ligums';
        $url = "$this->path/paraksti/sessions";
        $this->getJson("$this->path/lv")->assertJsonPath('review', null);
        $this->postJson($url, ['method' => 'eid', 'review' => 'ignored', 'consent' => true])->assertConflict();
        $this->postJson($booking.'/payment-intent')->assertOk();
        $input = $this->input();
        $path = $this->start();
        foreach (['cancelled_at', 'expired_at', 'beigu_laiks'] as $field) {
            DB::table('rezervacija')->update([$field => now()->subSecond()]);
            $this->postJson($path, ['action' => 'confirm'])->assertConflict();
            $this->postJson($url, $input)->assertConflict();
            if ($field !== 'beigu_laiks') {
                DB::table('rezervacija')->update([$field => null]);
            }
        }
        $this->assertDatabaseCount('dokumenta_paraksts', 0);
    }
}
