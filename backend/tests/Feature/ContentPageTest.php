<?php

namespace Tests\Feature;

use App\Models\ContentPage;
use App\Models\Persona;
use Database\Seeders\ContentPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContentPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_read_all_public_content_but_never_receive_legal_drafts(): void
    {
        $this->seed(ContentPageSeeder::class);
        $this->assertDatabaseCount('content_pages', 9);
        $this->assertDatabaseCount('content_page_versions', 5);

        foreach (ContentPage::all() as $page) {
            foreach ($page->translations as $locale => $text) {
                $response = $this->getJson("/api/content/$page->slug", ['Accept-Language' => $locale])
                    ->assertOk()->assertHeader('Content-Language', $locale);
                $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

                if ($page->legal) {
                    $response->assertExactJson(['legal' => true, 'status' => 'draft']);
                } else {
                    $response->assertJsonPath('status', 'published')
                        ->assertJsonPath('title', $text['title'])->assertJsonPath('body', $text['body'])
                        ->assertJsonPath('version', 1)->assertJsonMissingPath('translations');
                }
            }
        }

        $this->getJson('/api/content/unknown')->assertNotFound();
        $this->getJson('/api/admin/content')->assertUnauthorized();
        $this->getJson('/api/admin/content/privacy-policy/versions/1')->assertUnauthorized();
    }

    public function test_publication_requires_a_verified_admin_and_preserves_every_legal_version(): void
    {
        $this->seed(ContentPageSeeder::class);
        $uri = '/api/admin/content/privacy-policy';
        $public = '/api/content/privacy-policy';
        $en = ['Accept-Language' => 'en'];
        $translations = ContentPage::where('slug', 'privacy-policy')->sole()->translations;
        $translations['en']['title'] = 'Reviewed privacy policy';
        $firstBody = $translations['en']['body'];

        $this->putJson($uri, ['revision' => 1, 'translations' => $translations])->assertUnauthorized();
        Sanctum::actingAs($this->account('klients'));
        $this->getJson('/api/admin/content')->assertForbidden();
        $this->putJson($uri, ['revision' => 1, 'translations' => $translations])->assertForbidden();
        $this->postJson("$uri/publish", ['revision' => 1, 'legal_reviewed' => true])->assertForbidden();
        Sanctum::actingAs($this->account('administrators', false));
        $this->postJson("$uri/publish", ['revision' => 1, 'legal_reviewed' => true])->assertForbidden();

        $admin = $this->account('administrators');
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/content')->assertOk()->assertJsonCount(9, 'pages')
            ->assertJsonFragment(['slug' => 'privacy-policy', 'has_draft' => true]);
        $this->putJson($uri, ['revision' => 1, 'translations' => ['en' => $translations['en']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['translations.lv', 'translations.ru']);
        $this->putJson($uri, ['revision' => 1, 'translations' => $translations])
            ->assertOk()->assertJsonPath('revision', 2)->assertJsonPath('has_draft', true);
        $this->getJson($public, $en)->assertExactJson(['legal' => true, 'status' => 'draft']);
        $this->postJson("$uri/publish", ['revision' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('legal_reviewed');
        $this->postJson("$uri/publish", ['revision' => 1, 'legal_reviewed' => true])->assertConflict();
        $this->postJson("$uri/publish", ['revision' => 2, 'legal_reviewed' => true])
            ->assertOk()->assertJsonPath('version', 1)->assertJsonPath('has_draft', false);
        $this->postJson("$uri/publish", ['revision' => 2, 'legal_reviewed' => true])
            ->assertOk()->assertJsonPath('version', 1);
        $this->getJson($public, $en)->assertOk()->assertJsonPath('version', 1)
            ->assertJsonPath('title', 'Reviewed privacy policy')->assertJsonPath('body', $firstBody);

        $translations['en']['body'] = 'Second reviewed text.';
        $this->putJson($uri, ['revision' => 2, 'translations' => $translations])
            ->assertOk()->assertJsonPath('revision', 3)->assertJsonPath('has_draft', true);
        $this->putJson($uri, ['revision' => 2, 'translations' => $translations])->assertConflict();
        $this->seed(ContentPageSeeder::class);
        $this->getJson($public, $en)->assertJsonPath('body', $firstBody);
        $this->postJson("$uri/publish", ['revision' => 3, 'legal_reviewed' => true])
            ->assertOk()->assertJsonPath('version', 2);
        $this->getJson($public, $en)->assertJsonPath('version', 2)->assertJsonPath('body', 'Second reviewed text.');
        $this->getJson("$uri/versions")->assertOk()->assertJsonPath('versions.0.number', 2)
            ->assertJsonCount(2, 'versions')->assertJsonMissingPath('versions.0.translations');
        $this->getJson("$uri/versions/1")->assertOk()->assertJsonPath('translations.en.body', $firstBody);
        $this->getJson("$uri/versions/2")->assertOk()->assertJsonPath('translations.en.body', 'Second reviewed text.');
        $this->getJson('/api/admin/audit?target=content_page')->assertOk()->assertJsonPath('total', 4);
        $this->assertDatabaseHas('administratora_darbiba', ['administrators_id' => $admin->getKey(), 'darbiba' => 'content_published']);
        $this->assertDatabaseCount('content_page_versions', 7);
    }

    private function account(string $role, bool $verified = true): Persona
    {
        return Persona::forceCreate([
            'vards' => 'Content',
            'uzvards' => 'Test',
            'epasts' => "$role-".(int) $verified.'@example.test',
            'loma' => $role,
            'email_verified_at' => $verified ? now() : null,
        ]);
    }
}
