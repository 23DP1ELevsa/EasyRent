<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rezervacija', function (Blueprint $table) {
            $table->timestamp('no_show_reported_at')->nullable();
            $table->timestamp('no_show_closed_at')->nullable();
        });
        Schema::create('pretenzija', function (Blueprint $table) {
            $table->foreignId('rezervacija_id')->primary()->constrained('rezervacija', 'rezervacija_id');
            $table->string('kind', 16);
            $table->string('statuss', 32)->index();
            $table->unsignedInteger('revision')->default(0);
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('proposed_cents')->nullable();
            $table->unsignedInteger('awarded_cents')->nullable();
            $table->unsignedInteger('balance_cents')->default(0);
            $table->unsignedInteger('refund_cents')->default(0);
            $table->json('categories')->nullable();
            $table->unsignedSmallInteger('clause')->nullable();
            // Only combined no-show refunds need a key independent of a deposit.
            $table->uuid('refund_key')->nullable()->unique();
            $table->timestamp('refund_started_at')->nullable();
            $table->string('stripe_refund_id', 100)->nullable()->unique();
            $table->string('error_code', 48)->nullable();
            $table->timestamps();
        });
        Schema::create('pretenzijas_darbiba', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rezervacija_id')->constrained('pretenzija', 'rezervacija_id');
            $table->unsignedInteger('revision');
            $table->unique(['rezervacija_id', 'revision']);
            $table->foreignId('persona_id')->nullable()->constrained('persona', 'persona_id');
            $table->string('role', 32);
            $table->string('event', 32);
            $table->string('statuss', 32);
            $table->text('details');
            $table->timestamp('created_at');
        });
        Schema::create('pretenzijas_pieradijums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('pretenzijas_darbiba');
            $table->string('mime_type', 32);
            $table->longText('content');
        });
        Schema::create('rental_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rezervacija_id')->constrained('rezervacija', 'rezervacija_id');
            $table->foreignId('persona_id')->constrained('persona', 'persona_id');
            $table->string('event', 48);
            $table->string('reference', 80);
            $table->unique(['persona_id', 'rezervacija_id', 'reference'], 'rental_notice_once');
            $table->timestamp('created_at');
            $table->timestamp('processed_at')->nullable()->index();
        });

        // Earlier deductions keep their original history and encrypted attachments.
        DB::table('drosibas_nauda')->whereIn('statuss', ['requested', 'disputed'])
            ->orderBy('rezervacija_id')->chunkById(200, function ($rows) {
                DB::table('pretenzija')->insert($rows->map(fn ($d) => [
                    'rezervacija_id' => $d->rezervacija_id, 'kind' => 'legacy',
                    'statuss' => $d->statuss === 'requested' ? 'waiting' : 'disputed',
                    'amount_cents' => $d->requested_cents, 'created_at' => $d->created_at, 'updated_at' => $d->updated_at,
                ])->all());
            }, 'rezervacija_id');
    }

    public function down(): void
    {
        if (DB::table('pretenzija')->exists() || DB::table('rental_notices')->exists()) {
            throw new RuntimeException('Claim or notification history exists. Use a forward migration.');
        }
        foreach (['rental_notices', 'pretenzijas_pieradijums', 'pretenzijas_darbiba', 'pretenzija'] as $name) {
            Schema::drop($name);
        }
        Schema::table('rezervacija', fn (Blueprint $table) => $table->dropColumn(['no_show_reported_at', 'no_show_closed_at']));
    }
};
