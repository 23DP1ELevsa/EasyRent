<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transportlidzeklis', function (Blueprint $table) {
            $table->unsignedInteger('deposit_cents')->default(0);
            $table->text('deposit_terms')->nullable();
        });
        // No row means no deposit, including bookings made before this migration.
        Schema::create('drosibas_nauda', function (Blueprint $table) {
            $table->foreignId('rezervacija_id')->primary()->constrained('rezervacija', 'rezervacija_id');
            $table->unsignedInteger('amount_cents');
            $table->text('terms')->nullable();
            $table->string('statuss', 32)->index();
            $table->unsignedInteger('requested_cents')->default(0);
            $table->unsignedInteger('retained_cents')->default(0);
            $table->unsignedInteger('refunded_cents')->default(0);
            $table->uuid('refund_key')->nullable()->unique();
            $table->timestamp('refund_started_at')->nullable();
            $table->string('stripe_refund_id', 100)->nullable()->unique();
            $table->string('error_code', 48)->nullable();
            $table->timestamps();
        });
        Schema::create('drosibas_naudas_darbiba', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rezervacija_id')->constrained('drosibas_nauda', 'rezervacija_id');
            $table->foreignId('persona_id')->nullable()->constrained('persona', 'persona_id');
            $table->string('role', 32);
            $table->string('event', 40);
            $table->unsignedInteger('amount_cents')->nullable();
            $table->text('reason')->nullable();
            $table->string('stripe_refund_id', 100)->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('drosibas_naudas_pieradijums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rezervacija_id')->constrained('drosibas_nauda', 'rezervacija_id');
            $table->string('mime_type', 32);
            $table->longText('content');
        });
    }

    public function down(): void
    {
        if (DB::table('drosibas_nauda')->exists() || DB::table('transportlidzeklis')->where('deposit_cents', '>', 0)->exists()) {
            throw new RuntimeException('Deposit history exists. Use a forward migration.');
        }
        Schema::drop('drosibas_naudas_pieradijums');
        Schema::drop('drosibas_naudas_darbiba');
        Schema::drop('drosibas_nauda');
        Schema::table('transportlidzeklis', fn (Blueprint $table) => $table->dropColumn(['deposit_cents', 'deposit_terms']));
    }
};
