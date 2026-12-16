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
            $table->boolean('hourly_rental_enabled')->default(false);
            $table->decimal('hourly_price', 10, 2)->nullable();
            $table->unsignedTinyInteger('max_hourly_duration')->nullable();
            $table->string('daily_pricing_type', 16)->default('24h');
            $table->time('daily_return_time')->nullable();
            $table->json('blocked_dates')->nullable();
        });
        Schema::table('rezervacija', function (Blueprint $table) {
            $table->json('pricing_snapshot')->nullable();
            $table->index(['transportlidzeklis_id', 'beigu_laiks', 'sakuma_laiks'], 'booking_period');
        });

        // Older payments set a global busy flag, even for future reservations.
        DB::table('transportlidzeklis')->where('statuss', 'aiznemts')
            ->whereNull('archived_at')->whereIn('transportlidzeklis_id', function ($query) {
                $query->from('rezervacija')->select('transportlidzeklis_id')->where('apmaksas_statuss', 'apmaksata');
            })->update(['statuss' => 'pieejams']);
    }

    public function down(): void
    {
        Schema::table('rezervacija', function (Blueprint $table) {
            $table->dropIndex('booking_period');
            $table->dropColumn('pricing_snapshot');
        });
        Schema::table('transportlidzeklis', function (Blueprint $table) {
            $table->dropColumn(['hourly_rental_enabled', 'hourly_price', 'max_hourly_duration',
                'daily_pricing_type', 'daily_return_time', 'blocked_dates']);
        });
    }
};
