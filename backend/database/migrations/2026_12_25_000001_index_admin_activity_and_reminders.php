<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'persona' => [['created_at']],
        'rezervacija' => [
            ['izveides_datums'],
            ['apmaksas_statuss', 'sakuma_laiks'],
            ['apmaksas_statuss', 'beigu_laiks'],
        ],
        'maksajums' => [['statuss', 'paid_at', 'created_at'], ['refund_status']],
        'stripe_refunds' => [['status', 'refunded_at']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $indexes) {
            Schema::table($name, function (Blueprint $table) use ($indexes) {
                foreach ($indexes as $columns) {
                    $table->index($columns);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => $indexes) {
            Schema::table($name, function (Blueprint $table) use ($indexes) {
                foreach ($indexes as $columns) {
                    $table->dropIndex($columns);
                }
            });
        }
    }
};
