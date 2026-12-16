<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('izlase', function (Blueprint $table) {
            $table->foreignId('klients_id')->constrained('klients', 'klients_id')->cascadeOnDelete();
            $table->foreignId('transportlidzeklis_id')->constrained('transportlidzeklis', 'transportlidzeklis_id')->cascadeOnDelete();
            $table->primary(['klients_id', 'transportlidzeklis_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('izlase');
    }
};
