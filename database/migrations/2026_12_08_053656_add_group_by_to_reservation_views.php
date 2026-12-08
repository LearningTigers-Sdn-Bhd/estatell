<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The grouping a saved view of the reservations list opens with. See docs/12-reservations/18-list-views.md#phase-4-group-by.
     */
    public function up(): void
    {
        Schema::table('reservation_views', function (Blueprint $table) {
            $table->string('group_by')->default('none');
        });

        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_group_by_check CHECK (group_by IN ('none', 'status', 'source', 'company', 'market_segment', 'sales_person', 'arrival_date', 'balance'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservation_views DROP CONSTRAINT reservation_views_group_by_check');

        Schema::table('reservation_views', function (Blueprint $table) {
            $table->dropColumn('group_by');
        });
    }
};
