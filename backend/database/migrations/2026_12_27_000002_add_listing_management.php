<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transportlidzeklis', function (Blueprint $table) {
            $table->unsignedBigInteger('veids_id')->nullable()->change();
            $table->string('marka', 50)->nullable()->change();
            $table->string('modelis', 50)->nullable()->change();
            $table->decimal('dienas_nomas_cena', 10, 2)->nullable()->change();
            $table->string('adrese', 255)->nullable()->change();
            $table->string('statuss', 12)->change();
            $table->json('draft_settings')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('views_count')->default(0);
        });

        // The old schema recorded creation, but had no separate publication date.
        DB::table('transportlidzeklis')->update(['published_at' => DB::raw('created_at')]);

        Schema::create('vehicle_view_receipts', function (Blueprint $table) {
            $table->foreignId('transportlidzeklis_id')->constrained('transportlidzeklis', 'transportlidzeklis_id')->cascadeOnDelete();
            $table->char('visitor', 64);
            $table->timestamp('viewed_at')->index();
            $table->primary(['transportlidzeklis_id', 'visitor']);
        });
    }

    public function down(): void
    {
        if (DB::table('transportlidzeklis')->where('statuss', 'draft')->exists()) {
            throw new \RuntimeException('Listing management cannot be rolled back while drafts exist.');
        }

        Schema::dropIfExists('vehicle_view_receipts');
        Schema::table('transportlidzeklis', function (Blueprint $table) {
            $table->dropColumn(['draft_settings', 'published_at', 'views_count']);
            $table->unsignedBigInteger('veids_id')->change();
            $table->string('marka', 50)->change();
            $table->string('modelis', 50)->change();
            $table->decimal('dienas_nomas_cena', 10, 2)->change();
            $table->string('adrese', 255)->change();
            $table->enum('statuss', ['pieejams', 'aiznemts', 'neaktivs'])->change();
        });
    }
};
