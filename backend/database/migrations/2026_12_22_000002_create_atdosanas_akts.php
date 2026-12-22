<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rezervacija', function (Blueprint $table) {
            // Existing reservations without handover retain the legacy deposit flow.
            $table->boolean('return_required')->default(false);
            $table->dateTime('returned_at')->nullable();
            $table->dateTime('return_signed_at')->nullable();
            $table->index(['transportlidzeklis_id', 'returned_at', 'faktiskais_sakums'], 'rental_possession');
        });
        Schema::create('atdosanas_akts', function (Blueprint $table) {
            $table->foreignId('rezervacija_id')->primary()->constrained('nodosanas_akts', 'rezervacija_id');
            $table->string('numurs')->unique();
            $table->string('statuss', 24);
            $table->unsignedInteger('versija');
            $table->unsignedInteger('redakcija');
            $table->longText('apskate');
            $table->timestamps();
        });
        Schema::create('atdosanas_foto', function (Blueprint $table) {
            $table->id('foto_id');
            $table->foreignId('rezervacija_id')->constrained('atdosanas_akts', 'rezervacija_id');
            $table->char('sha256', 64);
            $table->longText('saturs');
        });
        Schema::create('atdosanas_versija', function (Blueprint $table) {
            $table->id('versija_id');
            $table->foreignId('rezervacija_id')->constrained('atdosanas_akts', 'rezervacija_id');
            $table->unsignedInteger('versija');
            $table->unique(['rezervacija_id', 'versija']);
            $table->longText('saturs');
            $table->char('sha256', 64);
            $table->longText('pdf');
            $table->char('pdf_sha256', 64);
        });
        Schema::create('atdosanas_darbiba', function (Blueprint $table) {
            $table->id('darbiba_id');
            $table->foreignId('rezervacija_id')->constrained('atdosanas_akts', 'rezervacija_id');
            $table->foreignId('persona_id')->constrained('persona', 'persona_id');
            $table->string('loma', 24);
            $table->string('notikums', 24);
            $table->unsignedInteger('versija');
            $table->unsignedInteger('redakcija');
            $table->unique(['rezervacija_id', 'redakcija']);
            $table->longText('izmainas');
            $table->dateTime('laiks');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('atdosanas_darbiba');
        Schema::dropIfExists('atdosanas_versija');
        Schema::dropIfExists('atdosanas_foto');
        Schema::dropIfExists('atdosanas_akts');
        Schema::table('rezervacija', function (Blueprint $table) {
            $table->dropIndex('rental_possession');
            $table->dropColumn(['return_required', 'returned_at', 'return_signed_at']);
        });
    }
};
