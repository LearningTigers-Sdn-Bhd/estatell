<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A saved view can also be grouped by a room field. See docs/12-reservations/18-list-views.md#phase-4-group-by.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE reservation_views DROP CONSTRAINT reservation_views_group_by_check');
        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_group_by_check CHECK (group_by IN ('none', 'status', 'source', 'company', 'market_segment', 'sales_person', 'arrival_date', 'balance', 'room_type', 'room_group', 'housekeeping_status', 'meal_time'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE reservation_views SET group_by = 'none' WHERE group_by IN ('room_type', 'room_group', 'housekeeping_status', 'meal_time')");
        DB::statement('ALTER TABLE reservation_views DROP CONSTRAINT reservation_views_group_by_check');
        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_group_by_check CHECK (group_by IN ('none', 'status', 'source', 'company', 'market_segment', 'sales_person', 'arrival_date', 'balance'))");
    }
};
