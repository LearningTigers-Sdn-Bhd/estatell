<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a property uses estatell for: the full PMS or only the Channel Manager. See
 * docs/01-platform/12-channel-manager-only.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->string('product', 30)->default('full_pms')->after('status');
        });

        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_product_check CHECK (product IN ('full_pms', 'channel_manager_only'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE properties DROP CONSTRAINT IF EXISTS properties_product_check');

        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('product');
        });
    }
};
