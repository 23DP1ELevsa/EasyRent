<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transportlidzeklis', fn (Blueprint $table) => $table->json('insurance')->nullable());
        Schema::table('rezervacija', fn (Blueprint $table) => $table->json('insurance_snapshot')->nullable());
    }

    public function down(): void
    {
        Schema::table('rezervacija', fn (Blueprint $table) => $table->dropColumn('insurance_snapshot'));
        Schema::table('transportlidzeklis', fn (Blueprint $table) => $table->dropColumn('insurance'));
    }
};
