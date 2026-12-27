<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faq_categories', function (Blueprint $table) {
            $table->id();
            $table->string('seed_key', 64)->nullable()->unique();
            $table->json('titles');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('faq_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('faq_categories')->restrictOnDelete();
            $table->string('seed_key', 64)->nullable()->unique();
            $table->json('translations');
            $table->string('link', 24)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('published')->default(false);
            $table->timestamps();
            $table->index(['category_id', 'published', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_entries');
        Schema::dropIfExists('faq_categories');
    }
};
