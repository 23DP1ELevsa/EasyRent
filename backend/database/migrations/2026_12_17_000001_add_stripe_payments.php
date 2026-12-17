<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // uq_maksajums_rezervacija_id already enforces a single payment per hold.
        Schema::table('maksajums', function (Blueprint $table) {
            $table->string('payment_method', 24)->default('legacy');
            $table->char('currency', 3)->default('eur');
            $table->boolean('is_test')->nullable();
            $table->string('stripe_intent_id', 100)->nullable()->unique();
            $table->string('stripe_charge_id', 100)->nullable()->unique();
            $table->string('stripe_status', 40)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->string('refund_status', 32)->nullable();
            $table->dateTime('sync_after')->nullable()->index();
            $table->uuid('sync_token')->nullable();
            $table->dateTime('sync_until')->nullable();
        });
        Schema::create('stripe_refunds', function (Blueprint $table) {
            $table->string('stripe_refund_id', 100)->primary();
            $table->foreignId('maksajums_id')->constrained('maksajums', 'maksajums_id');
            $table->unsignedBigInteger('amount_cents');
            $table->string('status', 32);
            $table->dateTime('requested_at');
            $table->dateTime('refunded_at')->nullable();
        });
        Schema::create('stripe_events', function (Blueprint $table) {
            $table->string('event_id', 100)->primary();
            $table->foreignId('maksajums_id')->constrained('maksajums', 'maksajums_id');
            $table->string('type', 80);
            $table->dateTime('processed_at');
        });
    }

    public function down(): void
    {
        if (DB::table('maksajums')->whereNotNull('is_test')->exists()) {
            throw new RuntimeException('Stripe history exists. Use a forward migration.');
        }
        Schema::drop('stripe_events');
        Schema::drop('stripe_refunds');
        Schema::table('maksajums', function (Blueprint $table) {
            $table->dropUnique(['stripe_intent_id']);
            $table->dropUnique(['stripe_charge_id']);
            $table->dropIndex(['sync_after']);
            $table->dropColumn(['payment_method', 'currency', 'is_test', 'stripe_intent_id', 'stripe_charge_id',
                'stripe_status', 'paid_at', 'refund_status', 'sync_after', 'sync_token', 'sync_until']);
        });
    }
};
