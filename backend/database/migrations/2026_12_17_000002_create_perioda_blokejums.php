<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perioda_blokejums', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transportlidzeklis_id')->constrained('transportlidzeklis', 'transportlidzeklis_id')->cascadeOnDelete();
            $table->dateTime('sakuma_laiks');
            $table->dateTime('beigu_laiks');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['transportlidzeklis_id', 'beigu_laiks', 'sakuma_laiks'], 'block_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perioda_blokejums');
    }
};
