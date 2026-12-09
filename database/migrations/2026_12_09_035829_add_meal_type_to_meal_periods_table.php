<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds which meal a period is. Existing periods are sorted by start time, as the Occupancy report did before:
     * breakfast before 11:00, lunch from 11:00 to before 16:00, dinner from 16:00.
     */
    public function up(): void
    {
        Schema::table('meal_periods', function (Blueprint $table) {
            $table->string('meal_type', 20)->default('other')->after('name');
        });

        DB::statement("ALTER TABLE meal_periods ADD CONSTRAINT meal_periods_meal_type_check CHECK (meal_type IN ('breakfast', 'lunch', 'dinner', 'other'))");
        DB::statement("UPDATE meal_periods SET meal_type = CASE
            WHEN starts_at < '11:00' THEN 'breakfast'
            WHEN starts_at < '16:00' THEN 'lunch'
            ELSE 'dinner'
        END");
    }

    public function down(): void
    {
        Schema::table('meal_periods', function (Blueprint $table) {
            $table->dropColumn('meal_type');
        });
    }
};
