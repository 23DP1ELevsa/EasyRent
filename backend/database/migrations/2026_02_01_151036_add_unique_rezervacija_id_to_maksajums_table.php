<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Older installations may still have several financial records per booking.
        if (DB::table('maksajums')->select('rezervacija_id')->groupBy('rezervacija_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Review duplicate payments before adding the booking constraint. No rows were removed.');
        }

        Schema::table('maksajums', function (Blueprint $table) {
            $table->unique('rezervacija_id', 'uq_maksajums_rezervacija_id');
        });
    }

    public function down(): void
    {
        Schema::table('maksajums', function (Blueprint $table) {
            $table->dropUnique('uq_maksajums_rezervacija_id');
        });
    }
};
