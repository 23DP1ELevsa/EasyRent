<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transportlidzeklis', function (Blueprint $table) {
            $table->json('papildu_tarifi')->nullable();
        });

        Schema::create('nomas_ligums', function (Blueprint $table) {
            $table->foreignId('rezervacija_id')->primary()->constrained('rezervacija', 'rezervacija_id');
            $table->string('numurs')->unique();
            $table->string('versija', 32);
            $table->dateTime('izveides_datums');
            $table->unsignedBigInteger('nomnieks_id');
            $table->unsignedBigInteger('iznomatajs_id');
            $table->longText('saturs');
            $table->char('sha256', 64);
        });

        Schema::create('nomas_liguma_pdf', function (Blueprint $table) {
            $table->id('fails_id');
            $table->foreignId('rezervacija_id')->constrained('nomas_ligums', 'rezervacija_id');
            $table->string('valoda', 2);
            $table->unique(['rezervacija_id', 'valoda']);
            $table->longText('saturs');
            $table->char('sha256', 64);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomas_liguma_pdf');
        Schema::dropIfExists('nomas_ligums');
        Schema::table('transportlidzeklis', fn (Blueprint $table) => $table->dropColumn('papildu_tarifi'));
    }
};
