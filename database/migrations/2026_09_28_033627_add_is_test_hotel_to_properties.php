<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marks the one hidden test hotel the AI test cases run against. The partial unique index allows only one.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#test-hotel.
 *
 * Dated just before the first migration that queries the Property model (added 2026-12-16): `HideTestHotel` filters
 * every Property query on this column, so it must exist before those migrations run on a fresh database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->boolean('is_test_hotel')->default(false);
        });

        DB::statement('CREATE UNIQUE INDEX properties_one_test_hotel ON properties (is_test_hotel) WHERE is_test_hotel');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS properties_one_test_hotel');

        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('is_test_hotel');
        });
    }
};
