<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('persona', 'persona_id');
            $table->foreignId('provider_id')->constrained('persona', 'persona_id');
            $table->foreignId('vehicle_id')->nullable()->constrained('transportlidzeklis', 'transportlidzeklis_id')->nullOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained('rezervacija', 'rezervacija_id')->nullOnDelete();
            $table->string('vehicle_name');
            $table->dateTime('client_archived_at')->nullable();
            $table->dateTime('provider_archived_at')->nullable();
            $table->dateTime('awaiting_reply_since')->nullable();
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->dateTime('last_activity_at');
            $table->unique(['client_id', 'provider_id', 'vehicle_id'], 'chat_parties_vehicle');
            $table->index(['client_id', 'client_archived_at', 'last_activity_at', 'id'], 'chat_client_inbox');
            $table->index(['provider_id', 'provider_archived_at', 'last_activity_at', 'id'], 'chat_provider_inbox');
        });
        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('persona', 'persona_id');
            $table->foreignId('recipient_id')->constrained('persona', 'persona_id');
            $table->uuid('client_key');
            $table->text('body')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('read_at')->nullable();
            $table->unsignedBigInteger('response_seconds')->nullable();
            $table->unique(['conversation_id', 'sender_id', 'client_key'], 'chat_retry_key');
            $table->index(['conversation_id', 'id'], 'chat_history');
            $table->index(['conversation_id', 'recipient_id', 'read_at', 'id'], 'chat_thread_unread');
            $table->index(['conversation_id', 'sender_id', 'id'], 'chat_sent');
            $table->index(['recipient_id', 'read_at', 'id'], 'chat_inbox_unread');
            $table->index(['recipient_id', 'id'], 'chat_latest_incoming');
            $table->index(['sender_id', 'id'], 'chat_latest_outgoing');
            $table->index(['sender_id', 'response_seconds'], 'chat_provider_replies');
        });
        Schema::create('chat_photos', function (Blueprint $table) {
            $table->foreignId('message_id')->primary()->constrained('chat_messages')->cascadeOnDelete();
            $table->longText('content');
        });

        Schema::table('rental_notices', function (Blueprint $table) {
            $table->unsignedBigInteger('rezervacija_id')->nullable()->change();
            $table->foreignId('chat_message_id')->nullable()->unique()->constrained('chat_messages')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('chat_conversations')->exists()) {
            throw new RuntimeException('Chat history exists. Use a forward migration.');
        }

        Schema::table('rental_notices', function (Blueprint $table) {
            $table->dropForeign(['chat_message_id']);
            $table->dropUnique(['chat_message_id']);
            $table->dropColumn('chat_message_id');
            $table->unsignedBigInteger('rezervacija_id')->nullable(false)->change();
        });
        Schema::drop('chat_photos');
        Schema::drop('chat_messages');
        Schema::drop('chat_conversations');
    }
};
