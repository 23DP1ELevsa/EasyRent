<?php

namespace Tests\Feature;

use App\Mail\ContactMessageMail;
use App\Models\Atsauksme;
use App\Models\IdentitatesVerifikacija;
use App\Models\Klients;
use App\Models\PakalpojumuSniedzejs;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\TransportliedzieklsVeids;
use App\Models\Transportlidzeklis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class AuthContactAndReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_register_and_is_asked_to_verify(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Test Client',
            'email' => 'new-client@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'loma' => 'klients',
            'kontakttalrunis' => '+37120000000',
            'bankas_konts' => 'LV80BANK0000435195001',
            'lietotajvards' => 'newclient',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('code', 'verification_required')
            ->assertJsonPath('email', 'new-client@example.com')
            ->assertJsonMissingPath('persona')
            ->assertJsonMissingPath('token');

        $this->assertDatabaseHas('persona', [
            'epasts' => 'new-client@example.com',
            'loma' => 'klients',
            'email_verified_at' => null,
        ]);

        $this->assertDatabaseHas('klients', [
            'lietotajvards' => 'newclient',
        ]);

        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    public function test_provider_registration_uses_geocoding_when_coordinates_are_missing(): void
    {
        Http::fake([
            'https://nominatim.openstreetmap.org/search*' => Http::response([
                ['lat' => '56.9496', 'lon' => '24.1052'],
            ], 200),
        ]);

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Provider Test',
            'email' => 'provider@example.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'loma' => 'pakalpojumu_sniedzejs',
            'kontakttalrunis' => '+37121111111',
            'bankas_konts' => 'LV80BANK0000435195002',
            'registracijas_numurs' => 'REG-123',
            'iela' => 'Brivibas iela',
            'majas_numurs' => '10',
            'pilseta' => 'Riga',
            'pasta_indekss' => 'LV-1010',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('code', 'verification_required')
            ->assertJsonMissingPath('token');

        Http::assertSentCount(1);

        $persona = Persona::forEmail('provider@example.com')->firstOrFail();
        $provider = $persona->pakalpojumuSniedzejs;

        $this->assertNotNull($provider);
        $this->assertSame('pakalpojumu_sniedzejs', $persona->loma);
        $this->assertSame('REG-123', $provider->registracijas_numurs);
        $this->assertEquals(56.9496, (float) $provider->latitude);
        $this->assertEquals(24.1052, (float) $provider->longitude);
    }

    public function test_registration_rejects_password_without_required_complexity(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Weak Password',
            'email' => 'weak@example.com',
            'password' => 'password1',
            'password_confirmation' => 'password1',
            'loma' => 'klients',
            'kontakttalrunis' => '+37120000000',
            'bankas_konts' => 'LV80BANK0000435195001',
            'lietotajvards' => 'weakclient',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_registration_validates_name_parts_before_persistence(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'First '.str_repeat('a', 51),
            'email' => 'long-name@example.test', 'password' => 'Secret123!', 'password_confirmation' => 'Secret123!',
            'loma' => 'klients', 'kontakttalrunis' => '+37120000000', 'lietotajvards' => 'long-name',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseEmpty('persona');
    }

    public function test_authenticated_user_can_logout_and_current_token_is_deleted(): void
    {
        $persona = $this->createClientPersona();
        $token = $persona->createToken('frontend');

        $this->withToken($token->plainTextToken)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertExactJson(['message' => 'OK']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_contact_mail_failure_keeps_message_contents_out_of_the_response_and_log(): void
    {
        $comment = 'Private support request text.';
        Mail::shouldReceive('to')->once()->andThrow(new TransportException($comment));
        Log::spy();

        $this->postJson('/api/contact', ['name' => 'Client', 'email' => 'client@example.test', 'comment' => $comment])
            ->assertStatus(503)->assertExactJson([]);
        Log::shouldHaveReceived('warning')->once()->with('Contact mail delivery failed.', ['exception_type' => TransportException::class]);
    }

    public function test_contact_endpoint_sends_email(): void
    {
        Mail::fake();

        $this->postJson('/api/contact', [
            'name' => 'EasyRent User',
            'email' => 'sender@example.com',
            'comment' => 'This is a valid contact message for backend feature testing.',
        ])
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);

        Mail::assertSent(ContactMessageMail::class, function (ContactMessageMail $mail) {
            return $mail->data['name'] === 'EasyRent User'
                && $mail->data['email'] === 'sender@example.com';
        });
    }

    public function test_review_index_returns_filtered_statistics_for_requested_vehicle(): void
    {
        $firstClient = $this->createClientPersona(['epasts' => 'first@example.com'], ['lietotajvards' => 'first_client']);
        $secondClient = $this->createClientPersona(['epasts' => 'second@example.com'], ['lietotajvards' => 'second_client']);
        $provider = $this->createProviderPersona();
        $type = $this->createVehicleType();
        $firstVehicle = $this->createVehicle($provider, $type, ['registracijas_numurs' => 'AAA-111']);
        $secondVehicle = $this->createVehicle($provider, $type, ['registracijas_numurs' => 'BBB-222']);

        Atsauksme::create([
            'klients_id' => $firstClient->klients->klients_id,
            'transportlidzeklis_id' => $firstVehicle->transportlidzeklis_id,
            'vertejums' => 5,
            'komentars' => 'Excellent',
            'datums' => now()->toDateString(),
        ]);

        Atsauksme::create([
            'klients_id' => $secondClient->klients->klients_id,
            'transportlidzeklis_id' => $firstVehicle->transportlidzeklis_id,
            'vertejums' => 3,
            'komentars' => 'Average',
            'datums' => now()->subDay()->toDateString(),
        ]);

        Atsauksme::create([
            'klients_id' => $firstClient->klients->klients_id,
            'transportlidzeklis_id' => $secondVehicle->transportlidzeklis_id,
            'vertejums' => 1,
            'komentars' => 'Other vehicle review',
            'datums' => now()->subDays(2)->toDateString(),
        ]);

        $this->getJson('/api/atsauksmes?transportlidzeklis_id='.$firstVehicle->transportlidzeklis_id)
            ->assertOk()
            ->assertJsonCount(2, 'atsauksmes')
            ->assertJsonPath('statistika.kopejais_atsauksmju_skaits', 2)
            ->assertJsonPath('statistika.kopejais_vertejums', 4)
            ->assertJsonPath('statistika.transportlidzekli.0.transportlidzeklis_id', $firstVehicle->transportlidzeklis_id)
            ->assertJsonPath('statistika.transportlidzekli.0.atsauksmju_skaits', 2)
            ->assertJsonPath('statistika.transportlidzekli.0.videjais_vertejums', 4);
    }

    public function test_client_can_update_only_their_own_review(): void
    {
        $this->withHeader('Accept-Language', 'lv');
        $author = $this->createClientPersona(['epasts' => 'author@example.com'], ['lietotajvards' => 'author_client']);
        $otherClient = $this->createClientPersona(['epasts' => 'other-reviewer@example.com'], ['lietotajvards' => 'other_client']);
        $provider = $this->createProviderPersona();
        $type = $this->createVehicleType();
        $vehicle = $this->createVehicle($provider, $type);
        $booking = $this->createReviewBooking($author, $vehicle);

        Sanctum::actingAs($author);

        $this->postJson('/api/atsauksmes', ['transportlidzeklis_id' => $vehicle->getKey(), 'vertejums' => 4])
            ->assertUnprocessable()->assertJsonValidationErrors('rezervacija_id');
        $this->getJson('/api/rezervacijas')->assertOk()->assertJsonPath('0.can_review', false);
        $this->postJson('/api/atsauksmes', ['rezervacija_id' => $booking->getKey(), 'vertejums' => 4])->assertConflict();
        $booking->forceFill(['returned_at' => now()->subDay()])->save();
        $this->postJson('/api/atsauksmes', ['rezervacija_id' => $booking->getKey(), 'vertejums' => 4])->assertConflict();
        $booking->forceFill(['return_signed_at' => now()->subDay()])->save();
        $this->getJson('/api/rezervacijas')->assertOk()->assertJsonPath('0.can_review', true);

        $createdReview = $this->postJson('/api/atsauksmes', [
            'rezervacija_id' => $booking->getKey(),
            'transportlidzeklis_id' => 999,
            'klients_id' => $otherClient->klients->getKey(),
            'vertejums' => 4,
            'komentars' => 'Initial review comment',
        ]);

        $reviewId = $createdReview->json('atsauksme.atsauksme_id');

        $createdReview
            ->assertCreated()
            ->assertJsonPath('message', 'Atsauksme pievienota.');
        $this->assertDatabaseHas('atsauksme', [
            'atsauksme_id' => $reviewId, 'rezervacija_id' => $booking->getKey(),
            'klients_id' => $author->klients->getKey(), 'transportlidzeklis_id' => $vehicle->getKey(),
        ]);
        $this->assertTrue(Schema::hasIndex('atsauksme', ['rezervacija_id'], 'unique'));
        $this->postJson('/api/atsauksmes', ['rezervacija_id' => $booking->getKey(), 'vertejums' => 1])->assertConflict();
        $this->getJson('/api/rezervacijas')->assertOk()->assertJsonPath('0.review.atsauksme_id', $reviewId);

        $this->travel(2)->days();
        $this->putJson('/api/atsauksmes/'.$reviewId, [
            'vertejums' => 5,
            'komentars' => 'Updated review comment',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Atsauksme atjaunināta.')
            ->assertJsonPath('atsauksme.vertejums', 5)
            ->assertJsonPath('atsauksme.datums', $createdReview->json('atsauksme.datums'))
            ->assertJsonPath('atsauksme.komentars', 'Updated review comment');

        $anotherBooking = $this->createReviewBooking($author, $vehicle, [
            'returned_at' => now()->subDay(), 'return_signed_at' => now()->subDay(),
        ]);
        $this->postJson('/api/atsauksmes', ['rezervacija_id' => $anotherBooking->getKey(), 'vertejums' => 2])->assertCreated();

        Sanctum::actingAs($otherClient);

        $this->postJson('/api/atsauksmes', ['rezervacija_id' => $booking->getKey(), 'vertejums' => 5])->assertNotFound();
        $this->putJson('/api/atsauksmes/'.$reviewId, [
            'vertejums' => 2,
            'komentars' => 'Should not be allowed',
        ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Nav atļauts rediģēt cita klienta atsauksmi.');
    }

    public function test_reviews_reject_self_reviews_and_unsuccessful_rentals(): void
    {
        $author = $this->createClientPersona();
        $provider = $this->createProviderPersona();
        $vehicle = $this->createVehicle($provider, $this->createVehicleType());
        $signed = ['returned_at' => now()->subDay(), 'return_signed_at' => now()->subDay()];
        Sanctum::actingAs($author);

        foreach ([
            ['apmaksas_statuss' => 'neapmaksata'],
            ['cancelled_at' => now()],
            ['expired_at' => now()],
            ['no_show_reported_at' => now()],
            ['no_show_closed_at' => now()],
        ] as $state) {
            $booking = $this->createReviewBooking($author, $vehicle, $state + $signed);
            $this->postJson('/api/atsauksmes', ['rezervacija_id' => $booking->getKey(), 'vertejums' => 5])->assertConflict();
        }

        $self = PakalpojumuSniedzejs::create($provider->only([
            'iela', 'majas_numurs', 'pilseta', 'pasta_indekss',
        ]) + ['persona_id' => $author->getKey(), 'registracijas_numurs' => 'SELF-TEST']);
        $selfVehicle = $this->createVehicle($self, $vehicle->veids);
        $booking = $this->createReviewBooking($author, $selfVehicle, $signed);
        $this->postJson('/api/atsauksmes', ['rezervacija_id' => $booking->getKey(), 'vertejums' => 5])->assertForbidden();
        $this->assertDatabaseCount('atsauksme', 0);
    }

    public function test_public_provider_trust_uses_completed_rentals_and_moderated_reviews(): void
    {
        $client = $this->createClientPersona(['vards' => 'Marta', 'uzvards' => 'Private']);
        $provider = $this->createProviderPersona(['created_at' => '2025-02-01 10:00:00']);
        $type = $this->createVehicleType();
        $published = $this->createVehicle($provider, $type);
        $archived = $this->createVehicle($provider, $type);
        $archived->forceFill(['archived_at' => now()])->save();
        $path = '/api/providers/'.$provider->getKey();

        $this->getJson($path)->assertOk()->assertExactJson([
            'id' => $provider->getKey(), 'name' => 'Test Provider', 'photo_url' => null,
            'verification_status' => 'unverified', 'average_rating' => null, 'review_count' => 0,
            'completed_rentals' => 0, 'member_since' => '2025-02-01',
        ]);
        $this->getJson($path.'/reviews')->assertOk()->assertExactJson(['reviews' => [], 'has_more' => false]);

        config(['identity.mode' => 'demo']);
        $demo = IdentitatesVerifikacija::forceCreate([
            'persona_id' => $provider->persona_id, 'session_id' => (string) Str::uuid(),
            'method' => 'smart_id', 'statuss' => 'verified', 'is_demo' => true,
            'expires_at' => now()->addMinute(), 'verified_at' => now(),
        ]);
        $this->getJson($path)->assertOk()->assertJsonPath('verification_status', 'demo');
        $demo->forceFill(['is_demo' => false])->save();

        Atsauksme::create([
            'klients_id' => $client->klients->getKey(), 'transportlidzeklis_id' => $published->getKey(),
            'vertejums' => 1, 'datums' => now()->toDateString(),
        ]);
        foreach ([[$published, 5, false], [$archived, 4, false], [$published, 1, true]] as [$vehicle, $rating, $hidden]) {
            $booking = $this->createReviewBooking($client, $vehicle, [
                'returned_at' => now()->subDay(), 'return_signed_at' => now()->subDay(),
            ]);
            $booking->review()->forceCreate([
                'klients_id' => $client->klients->getKey(), 'transportlidzeklis_id' => $vehicle->getKey(),
                'vertejums' => $rating, 'komentars' => 'Review', 'datums' => now()->toDateString(),
                'moderation_hidden_at' => $hidden ? now() : null,
            ]);
        }
        $this->createReviewBooking($client, $published);
        $this->getJson($path)->assertOk()->assertJsonPath('verification_status', 'verified')
            ->assertJsonPath('completed_rentals', 3)->assertJsonPath('review_count', 2)->assertJsonPath('average_rating', 4.5);
        $this->getJson($path.'/reviews')->assertOk()->assertJsonCount(2, 'reviews')
            ->assertJsonPath('reviews.0.author', 'Marta')->assertJsonPath('reviews.0.rating', 4)
            ->assertJsonPath('reviews.0.published_on', now()->toDateString())
            ->assertJsonMissingPath('reviews.0.klients_id')->assertJsonMissingPath('reviews.0.rezervacija_id');
        $this->getJson('/api/transport/'.$published->getKey())->assertOk()->assertJsonPath('provider_trust.average_rating', 4.5);
        $this->getJson('/api/transport?sniedzejs_id='.$provider->getKey().'&statuss=pieejams')
            ->assertOk()->assertJsonCount(1)->assertJsonMissingPath('0.provider_trust');

        $provider->persona->delete();
        $this->getJson($path)->assertNotFound();
        $this->getJson($path.'/reviews')->assertNotFound();
    }

    public function test_provider_can_publish_replace_and_remove_their_own_profile_photo(): void
    {
        $provider = $this->createProviderPersona();
        $other = $this->createProviderPersona();
        $client = $this->createClientPersona();
        $path = '/api/profile/provider-photo';
        $publicPath = '/api/providers/'.$provider->getKey().'/photo';
        $this->get($publicPath)->assertNotFound();

        Sanctum::actingAs($client);
        $this->postJson($path)->assertForbidden();
        $this->deleteJson($path)->assertForbidden();

        Sanctum::actingAs($provider->persona);
        $this->post($path, ['photo' => UploadedFile::fake()->image('avatar.png', 640, 480)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('photo_url', $publicPath);
        $this->post($path, ['photo' => UploadedFile::fake()->image('new-avatar.png')], ['Accept' => 'application/json'])->assertOk();
        $this->assertDatabaseCount('provider_profile_photos', 1);
        $publicPhoto = $this->get($publicPath)->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent();
        $this->assertSame([320, 320], array_slice(getimagesizefromstring($publicPhoto), 0, 2));
        $this->getJson('/api/providers/'.$provider->getKey())->assertOk()->assertJsonPath('photo_url', $publicPath);

        Sanctum::actingAs($other->persona);
        $this->deleteJson($path, ['sniedzejs_id' => $provider->getKey()])->assertNoContent();
        $this->get($publicPath)->assertOk();

        Sanctum::actingAs($provider->persona);
        $this->deleteJson($path)->assertNoContent();
        $this->get($publicPath)->assertNotFound();
    }

    private function createReviewBooking(Persona $client, Transportlidzeklis $vehicle, array $state = []): Rezervacija
    {
        return $client->klients->rezervacijas()->forceCreate($state + [
            'transportlidzeklis_id' => $vehicle->getKey(), 'apmaksas_statuss' => 'apmaksata',
            'sakuma_laiks' => now()->subDays(3), 'beigu_laiks' => now()->subDay(),
            'rezervacijas_datums' => now()->subDays(5)->toDateString(), 'kopa_summa' => 90,
        ]);
    }

    public function test_api_messages_and_validation_follow_accept_language(): void
    {
        foreach ([
            ['ru-RU', 'ru', 'Неверная электронная почта или пароль.', 'Поле «электронная почта» обязательно.', 'Войдите в аккаунт.'],
            ['en-GB', 'en', 'The email or password is incorrect.', 'The email field is required.', 'Please sign in.'],
            ['fr-FR', 'lv', 'Nepareizs e-pasts vai parole', 'Lauks “e-pasts” ir obligāts.', 'Nepieciešama autentifikācija.'],
        ] as [$requested, $locale, $credentials, $required, $signIn]) {
            $headers = ['Accept-Language' => $requested];
            $this->postJson('/api/auth/login', ['email' => 'unknown@example.com', 'password' => 'Password123!'], $headers)
                ->assertUnprocessable()->assertJsonPath('message', $credentials)->assertHeader('Content-Language', $locale);
            $this->postJson('/api/auth/login', ['password' => 'Password123!'], $headers)
                ->assertUnprocessable()->assertJsonPath('errors.email.0', $required);
            $this->getJson('/api/profile/deletion-check', $headers)
                ->assertUnauthorized()->assertJsonPath('message', $signIn);
        }
    }

    private function createClientPersona(array $personaOverrides = [], array $clientOverrides = []): Persona
    {
        $suffix = uniqid();

        $persona = Persona::forceCreate(array_merge([
            'vards' => 'Test',
            'uzvards' => 'Client',
            'epasts' => "client-{$suffix}@example.com",
            'email_verified_at' => now(),
            'parole' => Hash::make('Secret123!'),
            'kontakttalrunis' => '+37120000000',
            'loma' => 'klients',
            'bankas_konts' => 'LV80BANK0000435195001',
        ], $personaOverrides));

        Klients::create(array_merge([
            'persona_id' => $persona->persona_id,
            'lietotajvards' => "client_{$suffix}",
        ], $clientOverrides));

        return $persona->fresh()->load('klients');
    }

    private function createProviderPersona(array $personaOverrides = [], array $providerOverrides = []): PakalpojumuSniedzejs
    {
        $suffix = uniqid();

        $persona = Persona::forceCreate(array_merge([
            'vards' => 'Test',
            'uzvards' => 'Provider',
            'epasts' => "provider-{$suffix}@example.com",
            'email_verified_at' => now(),
            'parole' => Hash::make('Secret123!'),
            'kontakttalrunis' => '+37121111111',
            'loma' => 'pakalpojumu_sniedzejs',
            'bankas_konts' => 'LV80BANK0000435195002',
        ], $personaOverrides));

        return PakalpojumuSniedzejs::create(array_merge([
            'persona_id' => $persona->persona_id,
            'registracijas_numurs' => "REG-{$suffix}",
            'iela' => 'Brivibas iela',
            'majas_numurs' => '10',
            'dzivokla_numurs' => null,
            'pilseta' => 'Riga',
            'pasta_indekss' => 'LV-1010',
            'latitude' => 56.9496,
            'longitude' => 24.1052,
        ], $providerOverrides));
    }

    private function createVehicleType(array $overrides = []): TransportliedzieklsVeids
    {
        $suffix = uniqid();

        return TransportliedzieklsVeids::create(array_merge([
            'nosaukums' => "Auto {$suffix}",
            'tips' => "auto_{$suffix}",
        ], $overrides));
    }

    private function createVehicle(PakalpojumuSniedzejs $provider, TransportliedzieklsVeids $type, array $overrides = []): Transportlidzeklis
    {
        $suffix = uniqid();

        return Transportlidzeklis::create(array_merge([
            'sniedzejs_id' => $provider->sniedzejs_id,
            'veids_id' => $type->veids_id,
            'marka' => 'Audi',
            'modelis' => 'A4',
            'atrumkarba' => 'Automāts',
            'degvielas_veids' => 'Dīzelis',
            'dienas_nomas_cena' => 65.00,
            'adrese' => 'Brivibas iela 10, Riga',
            'statuss' => 'pieejams',
            'registracijas_numurs' => "TEST-{$suffix}",
        ], $overrides));
    }
}
