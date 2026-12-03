<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The rooms and beds sold on a complimentary rate plan, part of rooms and beds sold. ADR leaves them out. Older
     * snapshots keep 0, so their stored ADR still matches their totals. See docs/20-night-audit/05-statistics.md.
     */
    public function up(): void
    {
        Schema::table('daily_statistics', function (Blueprint $table) {
            $table->unsignedInteger('complimentary_sold')->default(0)->after('beds_sold');
        });

        DB::statement('ALTER TABLE daily_statistics ADD CONSTRAINT daily_statistics_complimentary_check CHECK (complimentary_sold <= rooms_sold + beds_sold)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE daily_statistics DROP CONSTRAINT daily_statistics_complimentary_check');

        Schema::table('daily_statistics', function (Blueprint $table) {
            $table->dropColumn('complimentary_sold');
        });
    }
};
