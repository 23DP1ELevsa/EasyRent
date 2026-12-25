<?php

namespace Tests\Feature;

use App\Claims\RentalNotices;
use App\Claims\RentalReminders;
use App\Mail\RentalNoticeMail;
use App\Mail\ReservationInvoiceMail;
use App\Mail\SigningMail;
use App\Models\Persona;
use App\Models\Rezervacija;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Laravel\Sanctum\Sanctum;
use Tests\Fixtures\CreatesHandover;
use Tests\TestCase;

final class RentalNoticesTest extends TestCase
{
    use CreatesHandover, RefreshDatabase;

    private function paid(): Rezervacija
    {
        config(['signing.mode' => 'demo']);
        $this->transport = $this->stripe();
        $base = $this->book();
        $this->postJson("$base/payment-intent")->assertOk();

        return Rezervacija::sole();
    }

    private function tick(): void
    {
        $this->artisan('rentals:notify')->assertSuccessful();
        $this->artisan('rentals:notify')->assertSuccessful();
    }

    private function countEvent(string $event, int $count = 2): void
    {
        $this->assertSame($count, DB::table('rental_notices')->where('event', $event)->count(), $event);
    }

    public function test_scheduler_runs_one_protected_notification_command_every_minute(): void
    {
        $event = collect(Schedule::events())->sole(fn ($event) => str_contains((string) $event->command, 'rentals:notify'));
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_failed_invoice_does_not_suppress_the_other_recipient_or_duplicate_the_charge(): void
    {
        $this->stripe();
        $base = $this->book();
        $mail = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->with($this->client->epasts)->once()->andThrow(new \RuntimeException('timeout'));
        Mail::shouldReceive('to')->with($this->owner->epasts)->once()->andReturn($mail->to($this->owner->epasts));
        $this->postJson("$base/payment-intent")->assertOk()->assertJsonPath('status', 'succeeded');
        $mail->assertSent(ReservationInvoiceMail::class, fn ($message) => $message->hasTo($this->owner->epasts));
        $this->countEvent('booking_paid');
        $this->assertDatabaseCount('maksajums', 1);
    }

    public function test_unanswered_cancellation_warns_provider_once_then_becomes_reviewable_without_money_moving(): void
    {
        $booking = $this->paid();
        $path = '/api/rezervacijas/'.$booking->getKey().'/claim';
        $this->travelTo($booking->sakuma_laiks->copy()->subHours(40));
        $this->postJson("$path/request_cancel", ['revision' => 0])->assertOk();
        $this->tick();
        $this->countEvent('cancel_reminder', 0);
        $this->travel(12)->hours();
        $this->tick();
        $this->countEvent('cancel_reminder', 1);
        $this->assertDatabaseHas('rental_notices', ['event' => 'cancel_reminder', 'persona_id' => $this->owner->getKey()]);
        $this->getJson($path)->assertJsonPath('can_review', false);
        $this->travel(4)->hours();
        $this->tick();
        $this->getJson($path)->assertJsonPath('can_review', true)->assertJsonPath('claim.statuss', 'waiting');
        $this->countEvent('start_24h', 0);
        $this->assertEmpty($this->transport->refunds);
    }

    public function test_rate_limit_retries_only_rejected_mail_and_timeout_is_never_replayed(): void
    {
        $booking = $this->paid();
        $this->travelTo($booking->sakuma_laiks->copy()->subHour());
        $rejection = new \Resend\Exceptions\ErrorException(['name' => 'rate_limit_exceeded', 'message' => 'slow down']);
        $mail = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->with($this->client->epasts)->once()->andThrow(new \RuntimeException('rejected', 0, $rejection));
        Mail::shouldReceive('to')->with($this->client->epasts)->once()->andReturn($mail->to($this->client->epasts));
        Mail::shouldReceive('to')->with($this->owner->epasts)->once()->andThrow(new \RuntimeException('timeout'));
        $this->tick();
        $this->tick();
        $this->countEvent('start_1h');
        $mail->assertSent(RentalNoticeMail::class, 1);
        $this->assertSame(0, DB::table('rental_notices')->whereNull('processed_at')->count());
    }

    public function test_both_parties_receive_one_notice_per_deadline_without_repeating_invoice_or_signature_mail(): void
    {
        $booking = $this->paid();
        $this->countEvent('booking_paid');
        $this->countEvent('contract_required');
        $this->travelTo($booking->sakuma_laiks->copy()->subHours(24)->subMinute());
        $this->tick();
        $this->countEvent('start_24h', 0);
        foreach ([24, 1] as $hours) {
            $this->travelTo($booking->sakuma_laiks->copy()->subHours($hours));
            $this->tick();
            $this->countEvent("start_{$hours}h");
        }
        $booking->faktiskais_sakums = $booking->sakuma_laiks;
        $booking->save();
        foreach ([24, 1] as $hours) {
            $this->travelTo($booking->beigu_laiks->copy()->subHours($hours)->addSeconds(42));
            $this->tick();
            $this->countEvent("end_{$hours}h");
        }
        Mail::assertSent(ReservationInvoiceMail::class, 2);
        Mail::assertSent(SigningMail::class, 2);
        Mail::assertSent(RentalNoticeMail::class, 8);
        Mail::assertSent(RentalNoticeMail::class, function ($mail) use ($booking) {
            $mail->assertSeeInText('/profile?section=reservations&booking='.$booking->getKey().'&target=booking', false);

            return $mail->hasTo($this->owner->epasts);
        });
    }

    public function test_short_late_unpaid_cancelled_and_finished_bookings_skip_stale_reminders(): void
    {
        $booking = $this->paid();
        $start = $booking->sakuma_laiks->toImmutable();
        $booking->beigu_laiks = $start->addHour();
        $booking->save();
        // Payment after the 24-hour deadline must not trigger catch-up.
        $booking->maksajumi()->update(['paid_at' => $start->subHours(23)]);
        $this->travelTo($start->subHours(23));
        $this->tick();
        $this->travelTo($start->subHour());
        foreach (['cancelled_at', 'expired_at', 'no_show_reported_at', 'returned_at', 'return_signed_at'] as $field) {
            $booking->$field = now();
            $booking->save();
            $this->tick();
            $booking->$field = null;
        }
        $booking->apmaksas_statuss = 'neapmaksata';
        $booking->save();
        $this->tick();
        $booking->apmaksas_statuss = 'apmaksata';
        $booking->faktiskais_sakums = $start;
        $booking->save();
        $this->travelTo($start);
        $this->tick();
        Mail::assertNotSent(RentalNoticeMail::class);
        $this->assertDatabaseCount('rental_notices', 4);
    }

    public function test_scheduler_recovers_only_the_latest_relevant_reminder_and_rechecks_before_delivery(): void
    {
        $booking = $this->paid();
        $start = $booking->sakuma_laiks->toImmutable();
        $end = $booking->beigu_laiks->toImmutable();
        $this->travelTo($start->subHours(12));
        RentalReminders::run();
        $this->countEvent('start_24h');
        $this->travelTo($start->subMinutes(37));
        $this->tick();
        $this->countEvent('start_1h');
        Mail::assertNotSent(RentalNoticeMail::class, fn ($mail) => $mail->event === 'start_24h');
        Mail::assertSent(RentalNoticeMail::class, 2);
        $booking->faktiskais_sakums = $start;
        $booking->save();
        $this->travelTo($end->subMinutes(14));
        $this->tick();
        $this->countEvent('end_24h', 0);
        $this->countEvent('end_1h');
        $this->travelTo($end);
        $this->assertFalse(RentalReminders::relevant($booking->getKey(), 'end_1h'));
    }

    public function test_no_catch_up_after_start_or_end(): void
    {
        $booking = $this->paid();
        $this->travelTo($booking->sakuma_laiks);
        $this->tick();
        $this->countEvent('start_24h', 0);
        $this->countEvent('start_1h', 0);
        $booking->faktiskais_sakums = now();
        $booking->save();
        $this->travelTo($booking->beigu_laiks);
        $this->tick();
        $this->countEvent('end_24h', 0);
        $this->countEvent('end_1h', 0);
    }

    public function test_document_windows_and_delay_between_queue_and_delivery(): void
    {
        $booking = $this->prepare();
        $this->tick();
        $this->countEvent('handover_required');
        $this->countEvent('contract_completed');
        $booking->faktiskais_sakums = now();
        $booking->save();
        $this->travelTo($booking->beigu_laiks->copy()->subHour());
        RentalReminders::run();
        $this->countEvent('end_1h');
        $booking->returned_at = now();
        $booking->save();
        $this->tick();
        $this->countEvent('return_required');
        Mail::assertNotSent(RentalNoticeMail::class, fn ($mail) => $mail->event === 'end_1h');
        $booking->return_signed_at = now();
        $booking->save();
        $this->travel(2)->hours();
        $this->tick();
        $this->countEvent('overdue', 0);
    }

    public function test_history_and_read_state_are_private_paginated_and_independent_of_email(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $booking = $this->paid();
        $prefs = ['email_reminders' => false, 'email_updates' => false];
        $this->putJson('/api/notifications/preferences', $prefs + ['loma' => 'administrators'])->assertOk()->assertExactJson($prefs);
        $this->assertSame('klients', $this->client->fresh()->loma);
        $this->putJson('/api/notifications/preferences', ['email_updates' => 'bad'])->assertUnprocessable();
        $this->travelTo($booking->sakuma_laiks->copy()->subHour());
        RentalNotices::parties($booking->getKey(), 'supplement', 'test-supplement');
        $this->tick();
        Mail::assertSent(RentalNoticeMail::class, 2);
        Mail::assertNotSent(RentalNoticeMail::class, fn ($mail) => $mail->hasTo($this->client->epasts));
        $list = $this->getJson('/api/notifications', ['Accept-Language' => 'ru'])->assertOk()
            ->assertJsonPath('unread', 4)->assertJsonPath('items.0.message', __('claims.start_1h', [], 'ru'))
            ->assertJsonPath('items.1.target', 'claim')->assertJsonPath('items.2.target', 'contract')
            ->assertJsonMissingPath('items.0.reference')->assertJsonMissingPath('items.0.persona_id');
        $first = $list->json('items.0.id');
        $this->patchJson("/api/notifications/read/$first")->assertOk()->assertJsonPath('unread', 3);
        $this->patchJson("/api/notifications/read/$first")->assertOk()->assertJsonPath('unread', 3);
        $this->patchJson('/api/notifications/read')->assertOk()->assertJsonPath('unread', 0);
        Sanctum::actingAs($this->owner);
        $this->getJson('/api/notifications/preferences')->assertJsonPath('email_updates', true);
        $this->patchJson("/api/notifications/read/$first")->assertNotFound();
        $this->getJson('/api/notifications?count_only=1')->assertExactJson(['unread' => 4]);
        for ($i = 0; $i < 20; $i++) {
            RentalNotices::parties($booking->getKey(), 'supplement', "test-$i");
        }
        $cursor = $this->getJson('/api/notifications')->assertJsonCount(20, 'items')->assertJsonPath('more', true)->json('items.19.id');
        $this->getJson("/api/notifications?before=$cursor")->assertJsonCount(4, 'items')->assertJsonPath('more', false);
    }

    public function test_priority_does_not_decide_cancel_or_allow_no_show_and_withdrawal_restores_handover(): void
    {
        $booking = $this->prepare();
        $base = dirname($this->path);
        $admin = Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]);
        Sanctum::actingAs($this->client);
        $this->postJson("$base/claim/request_cancel", ['revision' => 0])->assertOk();
        $this->tick();
        $this->countEvent('cancel_priority', 3);
        $this->countEvent('handover_required', 0);
        Sanctum::actingAs($admin);
        $this->getJson("$base/claim")->assertJsonPath('can_review', true)->assertJsonPath('claim.revision', 2);
        Sanctum::actingAs($this->owner);
        $this->postJson("$base/claim/withdraw_cancel", ['revision' => 2])->assertForbidden();
        $this->travel(2)->hours();
        $this->postJson("$base/claim/no_show", ['revision' => 2, 'reason' => 'Absent'])->assertConflict();
        Sanctum::actingAs($this->client);
        $this->postJson("$base/claim/withdraw_cancel", ['revision' => 1])->assertConflict();
        $this->postJson("$base/claim/withdraw_cancel", ['revision' => 2])->assertOk()
            ->assertJsonPath('claim.history.1.event', 'cancel_priority')->assertJsonPath('claim.history.2.event', 'cancel_withdrawn')
            ->assertJsonPath('booking.can_cancel_paid', true)->assertJsonPath('claim.priority_at', null);
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/claims/'.$booking->getKey().'/review', ['revision' => 2])->assertConflict();
        Sanctum::actingAs($this->owner);
        $this->postJson("$base/claim/approve_cancel", ['revision' => 2])->assertConflict();
        $this->edit('save', 0, [])->assertOk();
        $this->assertEmpty($this->transport->refunds);
        $this->assertNull($booking->fresh()->no_show_reported_at);
        $this->assertSame('paid', $booking->fresh()->deposit->statuss);
    }

    public function test_withdrawal_cannot_override_admin_review_or_another_request(): void
    {
        $booking = $this->prepare();
        $base = dirname($this->path);
        Sanctum::actingAs($this->client);
        $this->postJson("$base/claim/request_cancel", ['revision' => 0])->assertOk();
        $this->postJson("$base/claim/withdraw_cancel", ['revision' => 1])->assertOk();
        $this->postJson("$base/claim/request_cancel", ['revision' => 2])->assertOk()->assertJsonPath('claim.withdrawn_at', null);
        $this->postJson("$base/claim/withdraw_cancel", ['revision' => 1])->assertConflict();
        $this->tick();
        $this->assertCount(1, Mail::sent(RentalNoticeMail::class, fn ($mail) => $mail->event === 'cancel_requested'));
        Sanctum::actingAs(Persona::forceCreate(['loma' => 'administrators', 'epasts' => 'admin@example.test', 'email_verified_at' => now()]));
        $this->postJson('/api/admin/claims/'.$booking->getKey().'/review', ['revision' => 4])->assertOk();
        Sanctum::actingAs($this->client);
        $this->postJson("$base/claim/withdraw_cancel", ['revision' => 5])->assertConflict();
        $this->assertEmpty($this->transport->refunds);
    }
}
