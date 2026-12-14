<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The most rooms one AI chat quote may hold. See docs/35-ai-assistant/01-overview.md#settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_settings', function (Blueprint $table) {
            $table->smallInteger('ai_max_quote_rooms')->default(4);
        });

        DB::statement('ALTER TABLE property_settings ADD CONSTRAINT property_settings_ai_max_quote_rooms_check CHECK (ai_max_quote_rooms BETWEEN 1 AND 10)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE property_settings DROP CONSTRAINT property_settings_ai_max_quote_rooms_check');

        Schema::table('property_settings', function (Blueprint $table) {
            $table->dropColumn('ai_max_quote_rooms');
        });
    }
};
