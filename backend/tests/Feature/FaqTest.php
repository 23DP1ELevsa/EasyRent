<?php

namespace Tests\Feature;

use App\Models\AdministratoraDarbiba;
use App\Models\FaqCategory;
use App\Models\FaqEntry;
use App\Models\Persona;
use Database\Seeders\FaqSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FaqTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_only_published_localized_content_in_order(): void
    {
        config(['rental.hold_minutes' => 28]);
        $this->seed(FaqSeeder::class);
        $general = FaqCategory::where('seed_key', 'general')->sole();
        $hidden = FaqEntry::where('seed_key', 'what-is-easyrent')->sole();
        $hidden->update(['published' => false]);
        FaqCategory::where('seed_key', 'bookings')->update(['sort_order' => 0]);
        FaqEntry::where('seed_key', 'payment-deadline')->update(['sort_order' => 0]);

        foreach (['lv' => 'Rezervācijas', 'ru' => 'Бронирование', 'en' => 'Bookings'] as $locale => $title) {
            $response = $this->getJson('/api/faq', ['Accept-Language' => $locale])
                ->assertOk()->assertHeader('Content-Language', $locale)
                ->assertJsonCount(9, 'categories')
                ->assertJsonMissing(['id' => $general->id, 'title' => $general->titles[$locale]])
                ->assertJsonPath('categories.0.title', $title)
                ->assertJsonMissingPath('categories.0.entries.0.translations')
                ->assertJsonMissingPath('categories.0.seed_key');
            $this->assertStringContainsString('28', $response->json('categories.0.entries.0.answer'));
        }
    }

    public function test_admin_validation_audit_and_seeding_preserve_edits(): void
    {
        $this->seed(FaqSeeder::class);
        $entry = FaqEntry::where('seed_key', 'register')->sole();
        $this->getJson('/api/admin/faq')->assertUnauthorized();
        Sanctum::actingAs($this->account('klients'));
        $this->putJson("/api/admin/faq/entries/$entry->id")->assertForbidden();
        Sanctum::actingAs($this->account('administrators', false));
        $this->postJson('/api/admin/faq/categories')->assertForbidden();

        $admin = $this->account('administrators');
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/faq/categories', ['titles' => ['lv' => 'Jauna kategorija'], 'sort_order' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors(['titles.ru', 'titles.en']);
        $category = $this->postJson('/api/admin/faq/categories', [
            'titles' => ['lv' => 'Jauna kategorija', 'ru' => 'Новая категория', 'en' => 'New category'],
            'sort_order' => 2,
        ])->assertCreated()->json('id');

        $translations = $entry->translations;
        $translations['lv']['question'] = 'Labots jautājums';
        $data = ['category_id' => $category, 'translations' => $translations, 'link' => 'support', 'sort_order' => 1, 'published' => false];
        $this->postJson('/api/admin/faq/entries', array_replace($data, ['link' => 'https://example.test']))
            ->assertUnprocessable()->assertJsonValidationErrors('link');
        $this->postJson('/api/admin/faq/entries', $data)->assertCreated()->assertJsonPath('published', false);
        $this->putJson("/api/admin/faq/entries/$entry->id", $data)->assertOk()->assertJsonPath('published', false);
        $this->putJson("/api/admin/faq/entries/$entry->id", $data)->assertOk();

        $original = $entry->translations['lv']['question'];
        $seededCategory = FaqCategory::where('seed_key', 'account')->sole();
        $titles = array_replace($seededCategory->titles, ['ru' => 'Изменённая категория']);
        $this->putJson("/api/admin/faq/categories/$seededCategory->id", ['titles' => $titles, 'sort_order' => 40])->assertOk();
        $this->seed(FaqSeeder::class);
        $this->assertSame($data, $entry->fresh()->only(array_keys($data)));
        $this->assertSame($titles, $seededCategory->fresh()->titles);
        $this->assertSame(40, $seededCategory->fresh()->sort_order);
        $this->assertSame(11, FaqCategory::count());
        $this->assertSame(24, FaqEntry::count());
        $this->assertDatabaseCount('administratora_darbiba', 4);
        $audit = AdministratoraDarbiba::where('objekta_veids', 'faq_entry')->where('darbiba', 'faq_updated')->sole();
        $this->assertSame($admin->getKey(), $audit->administrators_id);
        $this->assertSame($original, $audit->iepriekseja_vertiba['translations']['lv']['question']);
        $this->assertSame($data, $audit->jauna_vertiba);
        $this->getJson('/api/admin/audit?target=faq_category')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/admin/faq')->assertOk()->assertJsonPath('categories.0.entries.0.published', false);
        $this->getJson('/api/faq')->assertOk()->assertJsonMissing(['question' => 'Labots jautājums']);
    }

    private function account(string $role, bool $verified = true): Persona
    {
        return Persona::forceCreate([
            'vards' => 'Test',
            'uzvards' => 'FAQ',
            'epasts' => "$role-".(int) $verified.'@example.test',
            'loma' => $role,
            'email_verified_at' => $verified ? now() : null,
        ]);
    }
}
