<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('atsauksme', function (Blueprint $table) {
            $table->foreignId('rezervacija_id')->nullable()->unique()
                ->constrained('rezervacija', 'rezervacija_id')->restrictOnDelete();
        });

        Schema::create('provider_profile_photos', function (Blueprint $table) {
            $table->foreignId('sniedzejs_id')->primary()
                ->constrained('pakalpojumu_sniedzejs', 'sniedzejs_id')->cascadeOnDelete();
            $table->mediumText('image');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_profile_photos');

        Schema::table('atsauksme', function (Blueprint $table) {
            $table->dropForeign(['rezervacija_id']);
            $table->dropUnique(['rezervacija_id']);
            $table->dropColumn('rezervacija_id');
        });
    }
};
