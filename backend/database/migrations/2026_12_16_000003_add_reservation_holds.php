<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rezervacija', function (Blueprint $table) {
            // NULL deadlines preserve the original pay-before-pickup rule.
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->index(['apmaksas_statuss', 'expired_at', 'cancelled_at', 'expires_at'], 'booking_expiry');
            $table->index(['klients_id', 'apmaksas_statuss', 'izveides_datums'], 'client_holds');
        });
    }

    public function down(): void
    {
        Schema::table('rezervacija', function (Blueprint $table) {
            $table->dropIndex('booking_expiry');
            $table->dropIndex('client_holds');
            $table->dropColumn(['expires_at', 'expired_at', 'cancelled_at']);
        });
    }
};
