<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_notices', function (Blueprint $table) {
            $table->timestamp('read_at')->nullable();
            $table->index(['persona_id', 'read_at']);
            $table->index(['persona_id', 'id']);
            $table->index(['rezervacija_id', 'reference']);
        });
        Schema::table('persona', function (Blueprint $table) {
            $table->boolean('email_reminders')->default(true);
            $table->boolean('email_updates')->default(true);
        });
        Schema::table('pretenzija', function (Blueprint $table) {
            $table->timestamp('priority_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pretenzija', fn (Blueprint $table) => $table->dropColumn(['priority_at', 'withdrawn_at']));
        Schema::table('persona', fn (Blueprint $table) => $table->dropColumn(['email_reminders', 'email_updates']));
        Schema::table('rental_notices', function (Blueprint $table) {
            $table->dropIndex(['persona_id', 'read_at']);
            $table->dropIndex(['persona_id', 'id']);
            $table->dropIndex(['rezervacija_id', 'reference']);
            $table->dropColumn('read_at');
        });
    }
};
