<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which occupancy rows the Timeline shows: Total, Split (Private rooms and Shared dorms) or Both. Split keeps what
     * properties see now. See docs/18-front-desk/03-stay-view.md#occupancy-rows.
     */
    public function up(): void
    {
        Schema::table('timeline_settings', function (Blueprint $table) {
            $table->string('occupancy_rows')->default('split');
        });

        DB::statement("ALTER TABLE timeline_settings ADD CONSTRAINT timeline_settings_occupancy_rows_check CHECK (occupancy_rows IN ('total', 'split', 'both'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('timeline_settings', function (Blueprint $table) {
            $table->dropColumn('occupancy_rows');
        });
    }
};
