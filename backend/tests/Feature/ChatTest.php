<?php

namespace Tests\Feature;

use App\Claims\RentalNotices;
use App\Models\ChatMessage;
use App\Models\LietotajaIerobezojums;
use App\Models\Persona;
use App\Support\TurnstileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\CreatesRentalAgreement;
use Tests\Fixtures\VehicleImages;
use Tests\TestCase;

final class ChatTest extends TestCase
{
    use CreatesRentalAgreement, RefreshDatabase;

    private const BASE = '/api/messages/conversations';

    private function open(): int
    {
        Sanctum::actingAs($this->client);

        return $this->postJson(self::BASE, ['vehicle_id' => $this->vehicle->getKey()])->assertOk()->json('id');
    }

    private function send(int $thread, string $text = 'Hello'): int
    {
        return $this->postJson(self::BASE."/$thread/messages", ['client_key' => (string) Str::uuid(), 'body' => $text])
            ->assertCreated()->json('message.id');
    }

    public function test_booking_and_listing_open_the_same_conversation_and_only_participants_have_access(): void
    {
        $this->getJson(self::BASE)->assertUnauthorized();
        $this->postJson(self::BASE, ['vehicle_id' => $this->vehicle->getKey()])->assertUnauthorized();
        $id = $this->open();
        $this->assertSame($id, $this->open());

        $booking = $this->vehicle->rezervacijas()->create([
            'klients_id' => $this->client->klients->getKey(), 'sakuma_laiks' => now()->addDay(), 'beigu_laiks' => now()->addDays(2),
            'rezervacijas_datums' => now(), 'kopa_summa' => 50, 'apmaksas_statuss' => 'apmaksata',
        ]);
        Sanctum::actingAs($this->owner);
        $this->postJson(self::BASE, ['reservation_id' => $booking->getKey()])->assertOk()->assertJsonPath('id', $id);
        $url = self::BASE."/$id";
        $this->getJson($url.'/messages')->assertOk()->assertJsonPath('conversation.reservation.status', 'confirmed');
        $this->assertDatabaseCount('chat_conversations', 1);
        $this->send($id);
        $other = Persona::forceCreate(['loma' => 'klients', 'epasts' => 'other@example.test', 'email_verified_at' => now()]);
        $other->klients()->create([]);
        Sanctum::actingAs($other);
        $this->postJson(self::BASE, ['reservation_id' => $booking->getKey()])->assertNotFound();
        $this->getJson($url.'/messages')->assertNotFound();
        $this->getJson("/api/messages/updates?conversation=$id&after=0")->assertNotFound();
        $this->patchJson($url.'/read', ['through' => 1])->assertNotFound();
        $this->patchJson($url.'/archive', ['archived' => true])->assertNotFound();
        $this->postJson($url.'/messages', ['client_key' => (string) Str::uuid(), 'body' => 'Hello'])->assertNotFound();
    }

    public function test_polling_read_receipts_notifications_and_archiving_are_scoped(): void
    {
        $id = $this->open();
        $url = self::BASE."/$id";
        $payload = ['client_key' => (string) Str::uuid(), 'body' => '<b>Plain text</b>', 'sender_id' => $this->owner->getKey()];
        $first = $this->postJson($url.'/messages', $payload)->assertCreated()->assertJsonPath('message.mine', true)->json('message.id');
        $this->postJson($url.'/messages', $payload)->assertOk()->assertJsonPath('message.id', $first);
        $second = $this->send($id, 'Newer');
        $this->assertDatabaseCount('rental_notices', 2);

        Sanctum::actingAs($this->owner);
        $this->getJson('/api/messages/updates')->assertOk()->assertJsonPath('unread', 2)->assertJsonPath('latest_outside.conversation_id', $id);
        $this->getJson("/api/messages/updates?conversation=$id&after=$first")->assertOk()
            ->assertJsonPath('latest_outside', null)->assertJsonPath('messages.0.id', $second)->assertJsonCount(1, 'messages');
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('unread', 2)
            ->assertJsonPath('items.0.conversation', $id)->assertJsonPath('items.0.target', 'messages');
        $this->patchJson($url.'/read', ['through' => $first])->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('notices_unread', 1);
        $this->getJson(self::BASE.'?q=test%20model')->assertOk()->assertJsonPath('items.0.unread', 1);
        $this->getJson(self::BASE.'?q=missing')->assertOk()->assertJsonCount(0, 'items');
        $this->patchJson($url.'/archive', ['archived' => true])->assertOk();
        $this->getJson(self::BASE)->assertOk()->assertJsonCount(0, 'items');
        $this->getJson(self::BASE.'?archived=1')->assertOk()->assertJsonPath('items.0.id', $id);
        $this->getJson($url.'/messages')->assertOk()->assertJsonPath('messages.0.body', '<b>Plain text</b>');
        $this->patchJson($url.'/archive', ['archived' => false])->assertOk();
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('items.0.id', $id);

        Sanctum::actingAs($this->client);
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('items.0.archived', false);
        $this->getJson("/api/messages/updates?conversation=$id&after=$second")->assertOk()
            ->assertJsonPath('read_through', $first)->assertJsonCount(0, 'messages');
        RentalNotices::deliver();
        Mail::assertNothingSent();
    }

    public function test_history_pages_are_chronological_without_overlap(): void
    {
        $id = $this->open();
        for ($number = 1; $number <= 32; $number++) {
            ChatMessage::forceCreate([
                'conversation_id' => $id, 'sender_id' => $this->client->getKey(), 'recipient_id' => $this->owner->getKey(),
                'client_key' => (string) Str::uuid(), 'body' => "Message $number",
            ]);
        }
        $url = self::BASE."/$id/messages";
        $first = $this->getJson($url)->assertOk()->assertJsonCount(30, 'messages')->assertJsonPath('older', true)
            ->assertJsonPath('messages.0.body', 'Message 3')->assertJsonPath('messages.29.body', 'Message 32')->json('messages.0.id');
        $this->getJson($url.'?before='.$first)->assertOk()->assertJsonCount(2, 'messages')->assertJsonPath('older', false)
            ->assertJsonPath('messages.0.body', 'Message 1')->assertJsonPath('messages.1.body', 'Message 2');
    }

    public function test_inbox_order_tracks_latest_message_and_sending_is_rate_limited_per_account(): void
    {
        $first = $this->open();
        $vehicle = $this->vehicle->replicate();
        $vehicle->registracijas_numurs = 'TEST-2';
        $vehicle->save();
        $this->travel(2)->seconds();
        $second = $this->postJson(self::BASE, ['vehicle_id' => $vehicle->getKey()])->assertOk()->json('id');
        $this->assertNotSame($first, $second);
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('items.0.id', $second);
        $this->travel(2)->seconds();
        $this->send($first);
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('items.0.id', $first);
        for ($count = 1; $count < 20; $count++) {
            $this->send($first);
        }
        $this->postJson(self::BASE."/$second/messages", ['client_key' => (string) Str::uuid(), 'body' => 'Rate limited'])
            ->assertTooManyRequests();
        Sanctum::actingAs($this->owner);
        $this->send($first, 'Reply');
    }

    public function test_photos_are_decoded_private_size_limited_and_unavailable_to_other_users(): void
    {
        $id = $this->open();
        $url = self::BASE."/$id/messages";
        $key = ['client_key' => (string) Str::uuid()];
        $this->post($url, $key + ['photo' => UploadedFile::fake()->createWithContent('photo.jpg', '<svg/>')], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->post($url, $key + ['photo' => VehicleImages::file()->size(1537)], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $photo = $this->post($url, $key + ['photo' => VehicleImages::file()], ['Accept' => 'application/json'])
            ->assertCreated()->json('message.photo_url');
        Sanctum::actingAs($this->owner);
        $response = $this->get($photo)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('image/jpeg', getimagesizefromstring($response->getContent())['mime']);
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'klients', 'epasts' => 'stranger@example.test', 'email_verified_at' => now()]));
        $this->getJson($photo)->assertNotFound();
        $this->getJson(self::BASE.'/'.($id + 1).'/messages/1/photo')->assertNotFound();
    }

    public function test_response_time_counts_one_reply_per_turn_and_requires_three_samples(): void
    {
        $id = $this->open();
        $trust = '/api/providers/'.$this->vehicle->sniedzejs_id;
        $this->getJson($trust)->assertOk()->assertJsonPath('average_reply_seconds', null);
        foreach ([2, 4, 6] as $minutes) {
            Sanctum::actingAs($this->client);
            $this->send($id);
            $this->travel(1)->minute();
            $this->send($id);
            $this->travel($minutes - 1)->minutes();
            Sanctum::actingAs($this->owner);
            $this->send($id);
            $this->send($id);
            $this->getJson($trust)->assertOk()->assertJsonPath('average_reply_seconds', $minutes === 6 ? 240 : null);
        }
    }

    public function test_inactive_accounts_cannot_send_and_deletion_preserves_the_other_partys_history(): void
    {
        $id = $this->open();
        $this->send($id);
        $url = self::BASE."/$id/messages";
        $admin = Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]);
        $restriction = $this->owner->restrictions()->forceCreate([
            'administrators_id' => $admin->getKey(), 'veids' => LietotajaIerobezojums::BLOCK,
            'sakuma_laiks' => now(), 'iemesls' => 'Test',
        ]);
        $payload = ['client_key' => (string) Str::uuid(), 'body' => 'Hello'];
        $this->postJson($url, $payload)->assertConflict();
        Sanctum::actingAs($this->owner);
        $this->postJson($url, $payload)->assertForbidden();
        $restriction->delete();
        $this->owner->delete();
        Sanctum::actingAs($this->client);
        $this->getJson($url)->assertOk()->assertJsonPath('conversation.can_send', false)->assertJsonCount(1, 'messages');
        $this->postJson($url, $payload)->assertConflict();
    }

    public function test_only_the_recipient_can_report_a_message_once_and_moderators_see_only_its_evidence(): void
    {
        $id = $this->open();
        $booking = $this->vehicle->rezervacijas()->create([
            'klients_id' => $this->client->klients->getKey(), 'sakuma_laiks' => now()->addDay(), 'beigu_laiks' => now()->addDays(2),
            'rezervacijas_datums' => now(), 'kopa_summa' => 50, 'apmaksas_statuss' => 'apmaksata',
        ]);
        $this->postJson(self::BASE, ['reservation_id' => $booking->getKey()])->assertOk()->assertJsonPath('id', $id);
        $posted = $this->post(self::BASE."/$id/messages", [
            'client_key' => (string) Str::uuid(), 'body' => '<b>Reported content</b>', 'photo' => VehicleImages::file(),
        ], ['Accept' => 'application/json'])->assertCreated()->json('message');
        $unrelated = $this->send($id, 'Private unreported content');

        config(['turnstile.enabled' => true, 'turnstile.secret_key' => 'fixture-secret']);
        Http::fake([TurnstileService::SITEVERIFY => Http::response([
            'success' => true, 'action' => 'report', 'hostname' => 'easyrent.vip', 'challenge_ts' => now()->toISOString(),
        ])])->preventStrayRequests();
        $report = ['objekta_veids' => 'message', 'objekta_id' => $posted['id'], 'iemesls' => 'spam', 'apraksts' => 'Unsolicited content'];
        $this->postJson('/api/reports', $report + ['turnstile_token' => 'own-message'])->assertNotFound();
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'klients', 'epasts' => 'stranger@example.test', 'email_verified_at' => now()]));
        $this->postJson('/api/reports', $report + ['turnstile_token' => 'private-message'])->assertNotFound();

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/reports', $report)->assertUnprocessable()->assertJsonPath('code', 'captcha_required');
        $reportId = $this->postJson('/api/reports', $report + ['turnstile_token' => 'incoming-message'])->assertCreated()->json('id');
        $this->postJson('/api/reports', array_replace($report, ['iemesls' => 'fraud', 'turnstile_token' => 'duplicate-message']))->assertConflict();
        $this->assertDatabaseCount('parkapuma_zinojums', 1);
        $this->assertDatabaseEmpty('lietotaja_ierobezojums');
        $path = '/api/admin/reports/'.$reportId;
        $this->getJson($path)->assertForbidden();
        $this->getJson($path.'/photo')->assertForbidden();
        $this->assertDatabaseEmpty('administratora_darbiba');

        $admin = Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]);
        Sanctum::actingAs($admin);
        $this->getJson(self::BASE."/$id/messages")->assertNotFound();
        $this->getJson($posted['photo_url'])->assertNotFound();
        $this->getJson('/api/admin/reports/'.$unrelated.'/photo')->assertNotFound();
        $this->getJson('/api/admin/reports?target=message&persona_id='.$this->client->getKey())->assertOk()
            ->assertJsonPath('total', 1)->assertJsonMissingPath('data.0.target');
        $detail = $this->getJson($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('report.reporter.persona_id', $this->owner->getKey())
            ->assertJsonPath('target.sender.persona_id', $this->client->getKey())
            ->assertJsonPath('target.body', '<b>Reported content</b>')
            ->assertJsonPath('target.vehicle_id', $this->vehicle->getKey())
            ->assertJsonPath('target.reservation_id', $booking->getKey())
            ->assertJsonMissingPath('target.conversation_id')->assertDontSee('Private unreported content');
        $this->get($detail->json('target.photo_url'))->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'no-store, private');
        foreach (['report_message_viewed', 'report_photo_viewed'] as $action) {
            $this->assertDatabaseHas('administratora_darbiba', [
                'administrators_id' => $admin->getKey(), 'darbiba' => $action,
                'objekta_veids' => 'report', 'objekta_id' => $reportId, 'jauna_vertiba' => null,
            ]);
        }
        $this->patchJson($path, ['statuss' => 'atrisinats'])->assertUnprocessable();
        $this->patchJson($path, ['statuss' => 'atrisinats', 'iemesls' => 'Decision recorded'])->assertOk();
    }

    public function test_messaging_restriction_can_be_applied_and_lifted_without_cutting_off_history_or_incoming_messages(): void
    {
        $id = $this->open();
        $url = self::BASE."/$id/messages";
        $this->send($id);
        $admin = Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]);
        Sanctum::actingAs($admin);
        $path = '/api/admin/users/'.$this->client->getKey().'/restrictions';
        $restriction = $this->postJson($path, [
            'veids' => LietotajaIerobezojums::MESSAGING, 'iemesla_kods' => 'spam',
            'duration' => '7d', 'iemesls' => 'Internal moderation notes',
        ])->assertCreated()->json('ierobezojums_id');

        Sanctum::actingAs($this->owner);
        $reply = $this->send($id, 'Still delivered');
        Sanctum::actingAs($this->client);
        $this->getJson('/api/auth/me')->assertOk();
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'messages')
            ->assertJsonPath('conversation.can_send', false)->assertJsonPath('conversation.send_restricted', true);
        $this->postJson($url, ['client_key' => (string) Str::uuid(), 'body' => 'Blocked'])
            ->assertForbidden()->assertJsonPath('code', 'action_restricted')->assertJsonPath('reason', null);
        $this->postJson(self::BASE, ['vehicle_id' => $this->vehicle->getKey()])->assertForbidden();
        $this->postJson('/api/reports', [
            'objekta_veids' => 'message', 'objekta_id' => $reply, 'iemesls' => 'abuse', 'apraksts' => 'Can still report incoming messages',
        ])->assertCreated();

        Sanctum::actingAs($admin);
        $this->patchJson($path.'/'.$restriction, ['iemesls' => 'Restriction lifted'])->assertOk();
        Sanctum::actingAs($this->client);
        $this->getJson($url)->assertOk()->assertJsonPath('conversation.can_send', true);
        $this->send($id, 'Allowed again');
    }
}
