<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->boolean('legal');
            $table->json('translations');
            $table->unsignedInteger('draft_revision')->default(1);
            $table->timestamps();
        });

        Schema::create('content_page_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_page_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->unsignedInteger('draft_revision');
            $table->json('translations');
            $table->timestamp('published_at');
            $table->unique(['content_page_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_page_versions');
        Schema::dropIfExists('content_pages');
    }
};
