<?php

namespace Tests\Feature;

use App\Models\LietotajaIerobezojums;
use App\Models\Persona;
use App\Models\Rezervacija;
use App\Models\TransportliedzieklsVeids;
use App\Models\TransportlidzeklaFoto;
use App\Models\Transportlidzeklis;
use App\Support\DrivingLicence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Fixtures\VehicleImages;
use Tests\TestCase;

class VehicleListingTest extends TestCase
{
    use RefreshDatabase;

    private Persona $owner;
    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->account('pakalpojumu_sniedzejs');
        $this->categoryId = TransportliedzieklsVeids::create(['nosaukums' => 'Auto', 'tips' => 'auto'])->getKey();
    }

    public function test_identity_required_only_for_new_listings(): void
    {
        $existing = $this->legacy();
        config(['identity.mode' => 'demo']);
        $this->api($this->owner, 'PUT', '/api/transport/'.$existing->getKey(), ['dienas_nomas_cena' => 45])->assertOk();
        $payload = $this->payload();
        $this->api($this->owner, 'POST', '/api/transport', $payload)->assertForbidden()->assertJsonPath('code', 'identity_required');
        $id = $this->api($this->owner, 'POST', '/api/profile/identity/sessions', ['method' => 'smart_id'])->assertCreated()->json('session_id');
        $this->api($this->owner, 'POST', "/api/profile/identity/sessions/$id/decision", ['action' => 'confirm'])->assertOk();
        $this->api($this->owner, 'POST', '/api/transport', $payload)->assertCreated();
    }

    public function test_multipart_create_saves_the_selected_cover_and_returns_only_catalog_metadata(): void
    {
        $payload = $this->payload([
            'photos' => [VehicleImages::file(), VehicleImages::file('jpg'), VehicleImages::file('webp')],
            'primary_photo_index' => '1',
        ]);
        $id = $this->api($this->owner, 'POST', '/api/transport', $payload)
            ->assertCreated()->assertJsonPath(DrivingLicence::FIELD, 'B')->json('transportlidzeklis_id');

        $jpegs = TransportlidzeklaFoto::where('transportlidzeklis_id', $id)->where('mime_type', 'image/jpeg')->sole();
        $catalog = $this->api(null, 'GET', '/api/transport')->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.photos_count', 3)->assertJsonMissingPath('0.photos')->assertJsonMissingPath('0.primary_photo');
        $url = $catalog->json('0.primary_photo_url');
        $this->assertStringStartsWith("/api/transport/$id/public-photos/{$jpegs->getKey()}?v=", $url);
        $this->assertStringNotContainsString($jpegs->attels, $catalog->getContent());
        $this->api(null, 'GET', "/api/transport/$id")->assertOk()->assertJsonPath('primary_photo_url', $url);
        $this->api(null, 'GET', "/api/transport/$id/public-photos")
            ->assertOk()->assertJsonCount(3)->assertJsonPath('0.url', $url);
        $image = $this->api(null, 'GET', $url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($payload['photos'][1]->getContent(), $image->getContent());
        $this->assertStringContainsString('no-cache', $image->headers->get('Cache-Control'));
        $this->get($url, ['If-None-Match' => $image->headers->get('ETag')])->assertStatus(304);
    }

    public function test_optional_deductible_is_independent_of_the_deposit(): void
    {
        $id = $this->api($this->owner, 'POST', '/api/transport', $this->payload(['deductible' => '0']))
            ->assertCreated()->assertJsonPath('deductible_cents', 0)->json('transportlidzeklis_id');
        $url = "/api/transport/$id";
        foreach ([-1, true, '12.345', [], '1e3', '1000000'] as $value) {
            $this->api($this->owner, 'PUT', $url, ['deductible' => $value])
                ->assertUnprocessable()->assertJsonValidationErrors('deductible');
        }
        $this->api($this->owner, 'PUT', $url, ['deductible' => '124.09'])->assertOk();
        $this->api($this->owner, 'PUT', $url, ['deposit' => ['enabled' => false]])
            ->assertOk()->assertJsonPath('deductible_cents', 12409);
        $this->api(null, 'GET', $url)->assertJsonPath('deductible_cents', 12409);
        $this->api($this->owner, 'PUT', $url, ['deductible' => null])
            ->assertOk()->assertJsonPath('deductible_cents', null);
    }

    public function test_deposit_settings_are_owner_only_and_validate_multipart_and_json(): void
    {
        $terms = ['enabled' => '1', 'amount' => '300.05', 'terms' => 'Return clean'];
        $id = $this->api($this->owner, 'POST', '/api/transport', $this->payload(['deposit' => $terms]))
            ->assertCreated()->assertJsonPath('deposit_cents', 30005)->json('transportlidzeklis_id');
        $url = "/api/transport/$id";
        $this->api($this->account('pakalpojumu_sniedzejs'), 'PUT', $url, ['deposit' => ['enabled' => false]])->assertForbidden();
        $this->api(null, 'GET', $url)->assertJsonPath('deposit_terms', 'Return clean');
        foreach ([-1, 0, true, '300.005', null, [], '1e3', '1000000'] as $amount) {
            $this->api($this->owner, 'PUT', $url, ['deposit' => ['enabled' => true, 'amount' => $amount]])
                ->assertUnprocessable()->assertJsonValidationErrors('deposit.amount');
        }
        foreach ([['enabled' => true], ['enabled' => false, 'amount' => '10'], ['enabled' => 3],
            ['amount' => 50], ['terms' => str_repeat('a', 2001)] + $terms, ['extra' => 'x'] + $terms] as $input) {
            $this->api($this->owner, 'PUT', $url, ['deposit' => $input])->assertUnprocessable();
        }
        $this->api($this->owner, 'PUT', $url, ['deposit_cents' => 2])->assertOk()->assertJsonPath('deposit_cents', 30005);
        $this->api($this->owner, 'PUT', $url, ['deposit' => ['enabled' => false]])
            ->assertOk()->assertJsonPath('deposit_cents', 0)->assertJsonPath('deposit_terms', null);
    }

    public function test_only_owner_can_manage_saved_discounts(): void
    {
        $payload = $this->payload(['discounts_enabled' => '1', 'discounts' => [
            ['minimum' => '3', 'unit' => 'day', 'percent' => '5'],
            ['minimum' => '7', 'unit' => 'hour', 'percent' => '2'],
        ]]);
        $id = $this->api($this->owner, 'POST', '/api/transport', $payload)->assertCreated()
            ->assertJsonPath('discounts.0.minimum', 7)->json('transportlidzeklis_id');
        $url = "/api/transport/$id";
        $this->api(null, 'GET', $url)->assertJsonPath('discounts.1.percent', 5);
        $client = $this->account('klients');
        $this->api($client, 'PUT', "/api/favorites/$id")->assertNoContent();
        $this->api($client, 'GET', '/api/favorites?page=1')->assertJsonPath('data.0.discounts.1.percent', 5);
        $this->api($this->account('pakalpojumu_sniedzejs'), 'PUT', $url, ['discounts' => []])->assertForbidden();
        $this->api($this->owner, 'PUT', $url, ['discounts_enabled' => false])->assertOk()->assertJsonCount(2, 'discounts');
        $this->api(null, 'GET', $url)->assertJsonMissingPath('discounts');
        $this->api(null, 'GET', '/api/transport?view=map')->assertJsonMissingPath('vehicles.0.discounts');
        $this->api($client, 'GET', '/api/favorites?page=1')->assertJsonMissingPath('data.0.discounts');
        $this->api($this->owner, 'GET', '/api/transport')->assertJsonCount(2, '0.discounts');
        $this->api($this->owner, 'GET', '/api/transport?view=map')
            ->assertJsonPath('vehicles.0.discounts.1', ['unit' => 'day', 'percent' => 5, 'minimum' => 3]);
        $this->api($this->owner, 'PUT', $url, ['discounts_enabled' => true])->assertOk()->assertJsonCount(2, 'discounts');
        $this->api($this->owner, 'PUT', $url, ['discounts' => []])->assertOk()->assertJsonCount(0, 'discounts');
    }

    public function test_map_catalog_groups_public_details_and_reads_live_availability(): void
    {
        $this->owner->pakalpojumuSniedzejs->update(['iela' => 'Testa 1-27', 'dzivokla_numurs' => '27']);
        $vehicle = $this->legacy(['dienas_nomas_cena' => 35.5, 'hourly_rental_enabled' => true, 'hourly_price' => 9]);
        $this->legacy(['dienas_nomas_cena' => 55]);
        $providerId = $vehicle->sniedzejs_id;
        $path = '/api/transport?view=map';
        $this->api(null, 'GET', $path)->assertOk()
            ->assertJsonCount(2, 'vehicles')->assertJsonCount(1, 'providers')
            ->assertJsonPath("providers.$providerId.pickup_location.address", 'Testa 1')
            ->assertJsonPath("types.$this->categoryId.nosaukums", 'Auto')
            ->assertJsonMissingPath("providers.$providerId.persona.epasts")
            ->assertJsonPath("providers.$providerId.persona.persona_id", $this->owner->getKey())
            ->assertJsonMissingPath("providers.$providerId.dzivokla_numurs")
            ->assertJsonMissingPath('vehicles.0.sniedzejs')
            ->assertJsonMissingPath('vehicles.0.registracijas_numurs')
            ->assertJsonPath('vehicles.0.blocked_until', null);
        $this->api($this->owner, 'GET', $path)->assertOk()
            ->assertJsonPath('vehicles.0.registracijas_numurs', $vehicle->registracijas_numurs);

        $vehicle->blocks()->create([
            'sakuma_laiks' => now()->subHour(),
            'beigu_laiks' => now()->addHour(),
        ]);
        $start = now()->addDay()->startOfHour();
        $end = $start->copy()->addHours(2);
        Rezervacija::create([
            'transportlidzeklis_id' => $vehicle->getKey(),
            'klients_id' => $this->account('klients')->klients->getKey(),
            'rezervacijas_datums' => today(),
            'sakuma_laiks' => $start,
            'beigu_laiks' => $end,
            'apmaksas_statuss' => 'apmaksata',
            'kopa_summa' => '35.50',
        ]);
        $catalog = $this->api(null, 'GET', "$path&min_cena=35.50&max_cena=35.50&statuss=pieejams&sniedzejs_id=$providerId&veids_id=$this->categoryId")
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'vehicles')->assertJsonPath('vehicles.0.transportlidzeklis_id', $vehicle->getKey());
        $this->assertEquals(35.5, $catalog->json('vehicles.0.dienas_nomas_cena'));
        $this->assertEquals(9, $catalog->json('vehicles.0.hourly_price'));
        $this->assertNotNull($catalog->json('vehicles.0.blocked_until'));
        $this->assertSame([
            ['sakuma_laiks' => $start->toISOString(), 'beigu_laiks' => $end->toISOString()],
        ], $catalog->json('vehicles.0.rezervacijas'));
        $this->api(null, 'GET', "$path&max_cena=0")->assertOk()
            ->assertExactJson(['vehicles' => [], 'providers' => [], 'types' => []]);
    }

    public function test_catalog_views_use_the_same_public_contact_and_keep_private_fields_out(): void
    {
        $this->owner->update(['kontakttalrunis' => '+37120000001']);
        $this->owner->pakalpojumuSniedzejs->update([
            'registracijas_numurs' => 'PRIVATE-ID', 'iela' => 'Testa 1-27', 'dzivokla_numurs' => '27',
        ]);
        $vehicle = $this->legacy(['adrese' => 'Testa 1-27']);
        $client = $this->account('klients');
        $id = $vehicle->getKey();
        $providerId = $vehicle->sniedzejs_id;
        $this->api($client, 'PUT', "/api/favorites/$id")->assertNoContent();

        $contact = $this->owner->only(['persona_id', 'vards', 'uzvards', 'kontakttalrunis']);
        foreach ([['/api/transport', '0.'], ["/api/transport/$id", ''], ['/api/favorites?page=1', 'data.0.']] as [$url, $prefix]) {
            $response = $this->api($client, 'GET', $url)->assertOk();
            $this->assertEquals($contact, $response->json($prefix.'sniedzejs.persona'));
            $response->assertJsonPath($prefix.'pickup_location.address', 'Testa 1')
                ->assertJsonMissingPath($prefix.'registracijas_numurs')
                ->assertJsonMissingPath($prefix.'sniedzejs.registracijas_numurs')
                ->assertJsonMissingPath($prefix.'sniedzejs.dzivokla_numurs');
        }
        $map = $this->api(null, 'GET', '/api/transport?view=map')->assertOk();
        $this->assertEquals($contact, $map->json("providers.$providerId.persona"));
        $map->assertJsonPath("providers.$providerId.pickup_location.address", 'Testa 1')
            ->assertJsonMissingPath('vehicles.0.registracijas_numurs');
        $this->api($this->owner, 'GET', "/api/transport/$id")
            ->assertJsonPath('registracijas_numurs', $vehicle->registracijas_numurs);

        $client->klients->atsauksmes()->create([
            'transportlidzeklis_id' => $id, 'vertejums' => 5, 'komentars' => 'Good', 'datums' => today(),
        ]);
        foreach (["/api/transport/$id", "/api/atsauksmes?transportlidzeklis_id=$id"] as $url) {
            $this->api(null, 'GET', $url)->assertOk()
                ->assertJsonPath('atsauksmes.0.klients.persona.persona_id', $client->getKey())
                ->assertJsonMissingPath('atsauksmes.0.klients.persona.epasts')
                ->assertJsonMissingPath('atsauksmes.0.klients.persona.kontakttalrunis');
        }
    }

    public function test_catalog_rejects_malformed_filters_before_querying(): void
    {
        foreach ([
            'view[]=map' => 'view',
            'view=unknown' => 'view',
            'veids_id[]=1' => 'veids_id',
            'sniedzejs_id=0' => 'sniedzejs_id',
            'statuss=unknown' => 'statuss',
            'min_cena=-1' => 'min_cena',
            'min_cena=&max_cena=35' => 'min_cena',
            'max_cena[]=35' => 'max_cena',
            'min_cena=35.01&max_cena=35' => 'max_cena',
            'licence_categories[foo]=B' => 'licence_categories',
        ] as $query => $field) {
            $this->api(null, 'GET', "/api/transport?$query")->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }
    }

    public function test_create_requires_photos_and_a_supported_licence_category(): void
    {
        $payload = $this->payload();
        unset($payload['photos']);
        $this->api($this->owner, 'POST', '/api/transport', $payload)->assertUnprocessable()->assertJsonValidationErrors('photos');
        $payload = $this->payload();
        unset($payload[DrivingLicence::FIELD]);
        $this->api($this->owner, 'POST', '/api/transport', $payload)->assertUnprocessable()->assertJsonValidationErrors(DrivingLicence::FIELD);
        $this->api($this->owner, 'POST', '/api/transport', $this->payload([DrivingLicence::FIELD => 'XYZ']))
            ->assertUnprocessable()->assertJsonValidationErrors(DrivingLicence::FIELD);
        $this->api($this->owner, 'POST', '/api/transport', $this->payload(['primary_photo_index' => 2]))
            ->assertUnprocessable()->assertJsonValidationErrors('primary_photo_index');
        $this->assertDatabaseEmpty('transportlidzeklis');
        $this->assertDatabaseEmpty('transportlidzekla_foto');
    }

    public function test_create_rolls_back_the_vehicle_and_first_photo_if_the_second_save_fails(): void
    {
        TransportlidzeklaFoto::creating(function (TransportlidzeklaFoto $photo) {
            return $photo->mime_type !== 'image/webp';
        });

        $this->api($this->owner, 'POST', '/api/transport', $this->payload([
            'photos' => [VehicleImages::file(), VehicleImages::file('webp')],
        ]))->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->assertDatabaseEmpty('transportlidzeklis');
        $this->assertDatabaseEmpty('transportlidzekla_foto');
    }

    public function test_create_and_replacement_validate_actual_file_type_size_and_count(): void
    {
        $invalid = [
            UploadedFile::fake()->createWithContent('fake.png', 'not an image'),
            UploadedFile::fake()->createWithContent('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            VehicleImages::file()->size(1537),
        ];
        foreach ($invalid as $photo) {
            $this->api($this->owner, 'POST', '/api/transport', $this->payload(['photos' => [$photo]]))
                ->assertUnprocessable()->assertJsonValidationErrors('photos.0');
        }
        $this->api($this->owner, 'POST', '/api/transport', $this->payload(['photos' => array_fill(0, 5, VehicleImages::file())]))
            ->assertUnprocessable()->assertJsonValidationErrors('photos');

        $id = $this->api($this->owner, 'POST', '/api/transport', $this->payload(['photos' => [VehicleImages::file()->size(1536)]]))
            ->assertCreated()->json('transportlidzeklis_id');
        $photoId = TransportlidzeklaFoto::sole()->getKey();
        $this->api($this->owner, 'POST', "/api/transport/$id/photos/$photoId", ['photo' => $invalid[0]])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->api(null, 'GET', "/api/transport/$id/public-photos/$photoId")->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_owner_can_change_and_replace_the_main_photo_at_capacity_and_cannot_delete_the_last(): void
    {
        $id = $this->legacy()->getKey();
        $photos = "/api/transport/$id/photos";
        $uploaded = $this->api($this->owner, 'POST', $photos, ['photos' => array_fill(0, 4, VehicleImages::file())])
            ->assertCreated()->assertJsonCount(4)->json();
        $this->api($this->owner, 'POST', $photos, ['photos' => [VehicleImages::file()]])
            ->assertUnprocessable()->assertJsonValidationErrors('photos');

        $main = $uploaded[2]['foto_id'];
        $this->api($this->owner, 'PATCH', "$photos/$main/primary")->assertNoContent();
        $this->api($this->owner, 'GET', $photos)->assertOk()->assertJsonPath('0.foto_id', $main);
        $oldUrl = $this->api(null, 'GET', "/api/transport/$id")->assertOk()->json('primary_photo_url');
        $oldEtag = $this->api(null, 'GET', $oldUrl)->assertOk()->headers->get('ETag');
        $this->api($this->owner, 'POST', "$photos/$main", ['photo' => VehicleImages::file('webp')])->assertNoContent();
        $newUrl = $this->api(null, 'GET', "/api/transport/$id")->assertOk()->assertJsonPath('photos_count', 4)->json('primary_photo_url');
        $this->assertNotSame($oldUrl, $newUrl);
        $this->get($oldUrl, ['If-None-Match' => $oldEtag])->assertOk()->assertHeader('Content-Type', 'image/webp');

        $this->api($this->owner, 'DELETE', "$photos/$main")->assertNoContent();
        $this->api(null, 'GET', $newUrl)->assertNotFound();
        $this->api(null, 'GET', "/api/transport/$id/public-photos")->assertOk()->assertJsonPath('0.foto_id', $uploaded[0]['foto_id']);
        foreach ([0, 1] as $index) {
            $this->api($this->owner, 'DELETE', $photos.'/'.$uploaded[$index]['foto_id'])->assertNoContent();
        }
        $this->api($this->owner, 'DELETE', $photos.'/'.$uploaded[3]['foto_id'])->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->assertDatabaseCount('transportlidzekla_foto', 1);
    }

    public function test_public_gallery_enforces_photo_ownership_and_live_visibility_even_with_an_etag(): void
    {
        $vehicle = $this->legacy();
        $id = $vehicle->getKey();
        $photo = $this->api($this->owner, 'POST', "/api/transport/$id/photos", ['photos' => [VehicleImages::file()]])
            ->assertCreated()->json('0.foto_id');
        $base = "/api/transport/$id/public-photos";
        $etag = $this->api(null, 'GET', "$base/$photo")->assertOk()->headers->get('ETag');
        $otherId = $this->legacy()->getKey();
        $this->api(null, 'GET', "/api/transport/$otherId/public-photos/$photo")->assertNotFound();
        $this->api(null, 'GET', '/api/transport/999999/public-photos')->assertNotFound();

        $admin = $this->account('administrators');
        $this->api($admin, 'PATCH', "/api/admin/vehicles/$id/visibility", ['hidden' => true, 'iemesls' => 'Inappropriate photo'])->assertOk();
        $this->get("$base/$photo", ['If-None-Match' => $etag])->assertNotFound();
        $this->api(null, 'GET', $base)->assertNotFound();
        $this->api($admin, 'GET', "/api/admin/vehicles/$id/photos/$photo")->assertOk();
        $this->api($admin, 'PATCH', "/api/admin/vehicles/$id/visibility", ['hidden' => false, 'iemesls' => 'Reviewed'])->assertOk();
        $this->api(null, 'GET', "$base/$photo")->assertOk();

        $vehicle->forceFill(['archived_at' => now()])->save();
        $this->api(null, 'GET', "$base/$photo")->assertNotFound();
        $this->api(null, 'GET', $base)->assertNotFound();
        $this->api($this->owner, 'GET', "/api/transport/$id/photos/$photo")->assertNotFound();
        $this->api($admin, 'GET', "/api/admin/vehicles/$id/photos/$photo")->assertOk();
    }

    public function test_photo_writes_require_ownership_and_respect_account_restrictions(): void
    {
        $id = $this->legacy()->getKey();
        $path = "/api/transport/$id/photos";
        $photo = $this->api($this->owner, 'POST', $path, ['photos' => [VehicleImages::file()]])->assertCreated()->json('0.foto_id');
        $other = $this->account('pakalpojumu_sniedzejs');
        $this->api($other, 'POST', $path, ['photos' => [VehicleImages::file()]])->assertNotFound();
        $this->api($other, 'POST', "$path/$photo", ['photo' => VehicleImages::file()])->assertNotFound();
        $this->api($other, 'DELETE', "$path/$photo")->assertNotFound();
        $this->api($other, 'PATCH', "$path/$photo/primary")->assertNotFound();
        $admin = $this->account('administrators');
        $this->api($admin, 'POST', '/api/admin/users/'.$this->owner->getKey().'/restrictions', [
            'veids' => LietotajaIerobezojums::LISTING, 'duration' => 'indefinite', 'iemesls' => 'Restriction',
        ])->assertCreated();
        $this->api($this->owner, 'POST', "$path/$photo", ['photo' => VehicleImages::file()])->assertForbidden();
        $this->api($this->owner, 'PUT', "/api/transport/$id", ['statuss' => 'neaktivs'])->assertOk();
        $this->api(null, 'GET', "/api/transport/$id/public-photos/$photo")->assertNotFound();
    }

    public function test_catalog_filters_exact_categories_with_or_and_combines_existing_filters(): void
    {
        $b = $this->legacy([DrivingLicence::FIELD => 'B']);
        $a2 = $this->legacy([DrivingLicence::FIELD => 'A2', 'dienas_nomas_cena' => 42]);
        $none = $this->legacy([DrivingLicence::FIELD => 'NONE']);
        $unknown = $this->legacy();
        $this->legacy([DrivingLicence::FIELD => 'A']);

        $this->api(null, 'GET', '/api/transport')->assertOk()->assertJsonCount(5);
        $this->api(null, 'GET', '/api/transport?licence_categories[]=A2')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.transportlidzeklis_id', $a2->getKey());
        $both = $this->api(null, 'GET', '/api/transport?licence_categories[]=B&licence_categories[]=A2')->assertOk();
        $this->assertEqualsCanonicalizing([$b->getKey(), $a2->getKey()], array_column($both->json(), 'transportlidzeklis_id'));
        $this->api(null, 'GET', "/api/transport?licence_categories[]=B&licence_categories[]=A2&max_cena=40&veids_id=$this->categoryId&statuss=pieejams")
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.transportlidzeklis_id', $b->getKey());
        $this->api(null, 'GET', '/api/transport?licence_categories[]=NONE')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.transportlidzeklis_id', $none->getKey());
        $this->api(null, 'GET', '/api/transport?licence_categories[]=UNKNOWN')->assertUnprocessable()
            ->assertJsonValidationErrors('licence_categories.0');
        $this->api(null, 'GET', '/api/transport/'.$unknown->getKey())->assertOk()
            ->assertJsonPath(DrivingLicence::FIELD, null)->assertJsonPath('photos_count', 0)->assertJsonPath('primary_photo_url', null);
    }

    public function test_admin_can_find_incomplete_listings_and_old_listings_remain_bookable_until_unpublished(): void
    {
        $legacy = $this->legacy();
        $id = $legacy->getKey();
        $path = "/api/transport/$id";
        $ready = $this->legacy([DrivingLicence::FIELD => 'NONE']);
        $this->api($this->owner, 'POST', '/api/transport/'.$ready->getKey().'/photos', ['photos' => [VehicleImages::file()]])->assertCreated();
        $admin = $this->account('administrators');
        foreach (['missing_photos', 'missing_licence'] as $filter) {
            $this->api($admin, 'GET', "/api/admin/vehicles?$filter=1")->assertOk()->assertJsonPath('total', 1)
                ->assertJsonPath('data.0.transportlidzeklis_id', $id);
        }
        $client = $this->account('klients');
        $this->stripe();
        $period = [
            'transportlidzeklis_id' => $id, 'sakuma_laiks' => now()->addDays(3)->toISOString(),
            'beigu_laiks' => now()->addDays(4)->toISOString(),
        ];
        $period['quote_token'] = $this->api($client, 'POST', '/api/rezervacijas/quote', $period)->assertOk()->json('quote_token');
        $reservationId = $this->api($client, 'POST', '/api/rezervacijas', $period)->assertCreated()->json('rezervacija_id');
        $this->api($this->owner, 'PUT', $path, ['statuss' => 'aiznemts'])->assertUnprocessable();
        $this->api($this->owner, 'PUT', $path, ['statuss' => 'neaktivs'])->assertOk();
        $this->api(null, 'GET', "$path/next-availability")->assertNotFound();
        $this->api(null, 'GET', $path)->assertNotFound();
        $company = '/api/transport?sniedzejs_id='.$this->owner->pakalpojumuSniedzejs->getKey();
        $this->api(null, 'GET', $company)->assertOk()->assertJsonMissing(['transportlidzeklis_id' => $id]);
        $this->api($this->owner, 'GET', $company)->assertOk()
            ->assertJsonFragment(['transportlidzeklis_id' => $id, 'statuss' => 'neaktivs']);
        $this->api($this->owner, 'PUT', $path, ['statuss' => 'pieejams'])->assertUnprocessable()
            ->assertJsonValidationErrors([DrivingLicence::FIELD, 'photos']);
        $this->api($client, 'POST', "/api/rezervacijas/$reservationId/payment-intent")
            ->assertOk()->assertJsonPath('status', 'succeeded');
        $this->api($this->owner, 'PUT', $path, [DrivingLicence::FIELD => 'unknown'])->assertUnprocessable()->assertJsonValidationErrors(DrivingLicence::FIELD);
        $photo = $this->api($this->owner, 'POST', "$path/photos", ['photos' => [VehicleImages::file()]])->assertCreated()->json('0.foto_id');
        $this->api(null, 'GET', "$path/public-photos/$photo")->assertNotFound();
        $this->api($this->owner, 'PUT', $path, ['statuss' => 'pieejams', DrivingLicence::FIELD => 'NONE'])->assertOk();
        $this->api(null, 'GET', "$path/public-photos/$photo")->assertOk();
        $this->assertDatabaseHas('rezervacija', ['rezervacija_id' => $reservationId, 'transportlidzeklis_id' => $id]);
    }

    public function test_favorites_are_private_persistent_idempotent_and_cascade_on_deletion(): void
    {
        $client = $this->account('klients');
        $other = $this->account('klients');
        $id = $this->legacy()->getKey();
        $url = "/api/favorites/$id";
        $this->api(null, 'GET', '/api/favorites')->assertUnauthorized();
        $this->api(null, 'PUT', $url)->assertUnauthorized();
        $this->api($this->owner, 'PUT', $url)->assertForbidden();
        $this->api($client, 'PUT', $url)->assertNoContent();
        $this->api($client, 'PUT', $url)->assertNoContent();
        $this->assertDatabaseCount('izlase', 1);
        $this->api($other, 'DELETE', $url)->assertNoContent();
        $this->api($other, 'GET', '/api/favorites?page=1')->assertJsonPath('total', 0);
        $client->tokens()->delete();
        $this->api($client, 'GET', '/api/favorites')->assertExactJson([$id]);
        $this->api($client, 'DELETE', $url)->assertNoContent();
        $this->assertDatabaseCount('izlase', 0);
        $this->api($client, 'PUT', $url)->assertNoContent();
        $this->api($other, 'PUT', $url)->assertNoContent();
        $other->klients->delete();
        $this->assertDatabaseCount('izlase', 1);
        $this->api($this->owner, 'DELETE', "/api/transport/$id")->assertSuccessful();
        $this->assertDatabaseCount('izlase', 0);
    }

    public function test_favorites_follow_catalog_visibility_and_current_prices(): void
    {
        $client = $this->account('klients');
        $vehicle = $this->legacy();
        $url = '/api/favorites/'.$vehicle->getKey();
        $this->api($client, 'PUT', $url)->assertNoContent();
        $vehicle->forceFill(['moderation_hidden_at' => now()])->save();
        $this->api($client, 'GET', '/api/favorites')->assertExactJson([]);
        $this->api($client, 'PUT', $url)->assertNotFound();
        $vehicle->forceFill(['moderation_hidden_at' => null, 'statuss' => 'neaktivs', 'dienas_nomas_cena' => 42])->save();
        $this->api($client, 'GET', '/api/favorites?page=1')->assertJsonPath('total', 0);
        $vehicle->update(['statuss' => 'pieejams']);
        $this->api($client, 'GET', '/api/favorites?page=1')->assertJsonPath('data.0.dienas_nomas_cena', '42.00');
        $this->api($this->account('administrators'), 'POST', '/api/admin/users/'.$this->owner->getKey().'/restrictions', [
            'veids' => LietotajaIerobezojums::BLOCK, 'duration' => 'indefinite', 'iemesls' => 'Restriction',
        ])->assertCreated();
        $this->api($client, 'GET', '/api/favorites?page=1')->assertJsonPath('total', 0);
        $this->assertDatabaseCount('izlase', 1);
    }

    public function test_favorites_paginate_and_exclude_archived_listings(): void
    {
        $client = $this->account('klients');
        for ($i = 0; $i < 13; $i++) {
            $vehicle = $this->legacy();
            $this->api($client, 'PUT', '/api/favorites/'.$vehicle->getKey())->assertNoContent();
        }
        $this->api($client, 'GET', '/api/favorites?page=1')->assertJsonCount(12, 'data')->assertJsonPath('total', 13);
        $this->api($client, 'GET', '/api/favorites?page=2')->assertJsonCount(1, 'data');
        $vehicle->forceFill(['archived_at' => now()])->save();
        $this->api($client, 'GET', '/api/favorites?page=1')->assertJsonPath('last_page', 1)->assertJsonPath('total', 12);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'veids_id' => $this->categoryId,
            'marka' => 'Toyota',
            'modelis' => 'Yaris',
            'atrumkarba' => 'Automāts',
            'degvielas_veids' => 'Benzīns',
            'dienas_nomas_cena' => 35,
            'statuss' => 'pieejams',
            'registracijas_numurs' => uniqid('QA-'),
            DrivingLicence::FIELD => 'B',
            'photos' => [VehicleImages::file()],
        ];
    }

    private function legacy(array $overrides = []): Transportlidzeklis
    {
        $data = $this->payload();
        unset($data['photos'], $data[DrivingLicence::FIELD]);

        return $this->owner->pakalpojumuSniedzejs->transportlidzekli()->create($overrides + $data + ['adrese' => 'Testa 1, Rīga']);
    }

    private function account(string $role): Persona
    {
        $person = Persona::forceCreate([
            'vards' => 'Test', 'uzvards' => 'Account', 'epasts' => uniqid().'@example.test',
            'loma' => $role, 'parole' => Hash::make('Secret123!'), 'email_verified_at' => now(),
        ]);
        if ($role === 'pakalpojumu_sniedzejs') {
            $person->pakalpojumuSniedzejs()->create(['iela' => 'Testa', 'majas_numurs' => '1', 'pilseta' => 'Rīga']);
        }
        if ($role === 'klients') {
            $person->klients()->create([]);
        }

        return $person;
    }

    private function api(?Persona $user, string $method, string $url, array $data = []): TestResponse
    {
        Auth::forgetGuards();
        $headers = $user ? ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken] : [];

        return $method === 'POST'
            ? $this->post($url, $data, $headers + ['Accept' => 'application/json'])
            : $this->json($method, $url, $data, $headers);
    }
}
