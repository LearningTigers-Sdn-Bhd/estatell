<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A child in a dorm has a bed of its own: a unit of no adults and exactly one child. Every other unit still needs
     * an adult. See docs/12-reservations/03-bed-bookings.md#children.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE reservation_units DROP CONSTRAINT reservation_units_adults_check');
        DB::statement('ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_adults_check CHECK (adults >= 1 OR (adults = 0 AND children = 1))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservation_units DROP CONSTRAINT reservation_units_adults_check');
        DB::statement('ALTER TABLE reservation_units ADD CONSTRAINT reservation_units_adults_check CHECK (adults >= 1)');
    }
};
