<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Turns the MarketCalendar feature off for every property, so a platform admin turns it on where it is wanted.
 * A removed migration (2026_12_23_000000) had turned it on for every property wherever it ran.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('features')->where('name', 'market-calendar')->delete();
    }

    public function down(): void
    {
        // Which properties had it on is not kept.
    }
};
