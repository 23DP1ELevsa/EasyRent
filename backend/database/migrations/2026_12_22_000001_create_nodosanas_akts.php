<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rezervacija', function (Blueprint $table) {
            $table->dateTime('faktiskais_sakums')->nullable();
        });
        // The agreement's primary key is also its reservation FK.
        Schema::create('nodosanas_akts', function (Blueprint $table) {
            $table->foreignId('rezervacija_id')->primary()->constrained('nomas_ligums', 'rezervacija_id');
            $table->string('numurs')->unique();
            $table->string('statuss', 24);
            $table->unsignedInteger('versija');
            $table->unsignedInteger('redakcija');
            $table->longText('apskate');
            $table->timestamps();
        });
        Schema::create('nodosanas_foto', function (Blueprint $table) {
            $table->id('foto_id');
            $table->foreignId('rezervacija_id')->constrained('nodosanas_akts', 'rezervacija_id');
            $table->char('sha256', 64);
            $table->longText('saturs');
        });
        Schema::create('nodosanas_versija', function (Blueprint $table) {
            $table->id('versija_id');
            $table->foreignId('rezervacija_id')->constrained('nodosanas_akts', 'rezervacija_id');
            $table->unsignedInteger('versija');
            $table->unique(['rezervacija_id', 'versija']);
            $table->longText('saturs');
            $table->char('sha256', 64);
            $table->longText('pdf');
            $table->char('pdf_sha256', 64);
        });
        Schema::create('nodosanas_darbiba', function (Blueprint $table) {
            $table->id('darbiba_id');
            $table->foreignId('rezervacija_id')->constrained('nodosanas_akts', 'rezervacija_id');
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
        Schema::dropIfExists('nodosanas_darbiba');
        Schema::dropIfExists('nodosanas_versija');
        Schema::dropIfExists('nodosanas_foto');
        Schema::dropIfExists('nodosanas_akts');
        Schema::table('rezervacija', fn (Blueprint $table) => $table->dropColumn('faktiskais_sakums'));
    }
};
