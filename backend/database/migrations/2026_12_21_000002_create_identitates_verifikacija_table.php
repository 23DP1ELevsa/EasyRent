<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identitates_verifikacija', function (Blueprint $table) {
            $table->id('verifikacija_id');
            $table->foreignId('persona_id')->constrained('persona', 'persona_id')->cascadeOnDelete();
            $table->uuid('session_id')->unique();
            $table->boolean('is_demo');
            $table->string('method', 24);
            $table->string('statuss', 16);
            $table->string('challenge', 32)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->string('failure_reason', 32)->nullable();
            $table->timestamps();
            $table->index(['persona_id', 'is_demo', 'verifikacija_id'], 'identity_latest');
            $table->index(['statuss', 'expires_at'], 'identity_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('identitates_verifikacija');
    }
};
