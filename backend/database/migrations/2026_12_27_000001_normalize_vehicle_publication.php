<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('transportlidzeklis')->where('statuss', 'aiznemts')->update(['statuss' => 'pieejams']);
    }

    public function down(): void
    {
        // Historical manual occupancy cannot be inferred from publication.
    }
};
