<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function document(Blueprint $table): void
    {
        $table->string('dokumenta_tips', 40);
        $table->unsignedBigInteger('dokuments_id');
        $table->string('versija', 32);
        $table->string('numurs');
        $table->char('snapshot_sha256', 64);
        $table->char('sha256', 64);
        $table->boolean('is_demo');
    }

    private function participant(Blueprint $table): void
    {
        $this->document($table);
        $table->foreignId('persona_id')->constrained('persona', 'persona_id');
        $table->string('loma', 24);
        $table->string('metode', 16);
        $table->string('statuss', 16);
    }

    public function up(): void
    {
        $version = ['dokumenta_tips', 'dokuments_id', 'versija'];
        Schema::create('parakstisanas_sesija', function (Blueprint $table) use ($version) {
            $table->id('meginajums_id');
            $this->participant($table);
            $table->uuid('sesija_id')->unique();
            $table->string('solis', 16);
            $table->string('kods', 32)->nullable();
            $table->dateTime('piekrita');
            $table->dateTime('expires_at');
            $table->dateTime('pabeigts')->nullable();
            $table->index([...$version, 'loma'], 'sesija_dokuments');
            $table->index(['statuss', 'expires_at']);
        });
        Schema::create('dokumenta_paraksts', function (Blueprint $table) use ($version) {
            $table->id('paraksts_id');
            $this->participant($table);
            $table->uuid('operacija_id')->unique();
            $table->foreignId('meginajums_id')->unique()->constrained('parakstisanas_sesija', 'meginajums_id');
            $table->text('vards');
            $table->text('uzvards');
            $table->dateTime('parakstits');
            $table->unique([...$version, 'loma'], 'paraksts_loma');
            $table->unique([...$version, 'persona_id'], 'paraksts_persona');
        });
        Schema::create('parakstits_dokuments', function (Blueprint $table) use ($version) {
            $table->id('fails_id');
            $this->document($table);
            $table->char('pdf_sha256', 64);
            $table->longText('saturs');
            $table->unique($version, 'parakstits_versija');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parakstits_dokuments');
        Schema::dropIfExists('dokumenta_paraksts');
        Schema::dropIfExists('parakstisanas_sesija');
    }
};
