<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transportlidzeklis', function (Blueprint $table) {
            $table->boolean('discounts_enabled')->default(false);
        });
        Schema::create('nomas_atlaide', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transportlidzeklis_id')->constrained('transportlidzeklis', 'transportlidzeklis_id')->cascadeOnDelete();
            $table->unsignedInteger('minimum_hours');
            $table->string('unit', 4);
            $table->unsignedTinyInteger('percent');
            $table->timestamps();
            $table->unique(['transportlidzeklis_id', 'minimum_hours']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomas_atlaide');
        Schema::table('transportlidzeklis', fn (Blueprint $table) => $table->dropColumn('discounts_enabled'));
    }
};
