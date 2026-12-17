<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('klients', function (Blueprint $table) {
            $table->unsignedBigInteger('balance_cents')->default(0);
        });
        Schema::create('wallet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('klients_id')->constrained('klients', 'klients_id');
            $table->foreignId('maksajums_id')->nullable()->unique()->constrained('maksajums', 'maksajums_id');
            $table->bigInteger('amount_cents');
            $table->string('reference', 100)->unique();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('wallet_entries')->exists()
            || \Illuminate\Support\Facades\DB::table('klients')->where('balance_cents', '<>', 0)->exists()) {
            throw new RuntimeException('Legacy balances or ledger entries exist. Preserve the accounting history.');
        }
        Schema::dropIfExists('wallet_entries');
        Schema::table('klients', fn (Blueprint $table) => $table->dropColumn('balance_cents'));
    }
};
