<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A tour: a facility booking on a day package's facility, priced from the day package for its party. It keeps the day
     * package, the adults and each child's age; `unit_amount` is the tour's price, charged once, and `quantity` is the
     * places it takes. See docs/09-packages/05-day-packages.md.
     */
    public function up(): void
    {
        Schema::table('facility_bookings', function (Blueprint $table) {
            $table->foreignId('tour_rate_plan_id')->nullable()->after('facility_id')->constrained('rate_plans')->restrictOnDelete();
            $table->unsignedSmallInteger('tour_adults')->nullable()->after('tour_rate_plan_id');
        });

        DB::statement('ALTER TABLE facility_bookings ADD CONSTRAINT facility_bookings_tour_check CHECK (
            (tour_rate_plan_id IS NULL AND tour_adults IS NULL)
            OR (tour_rate_plan_id IS NOT NULL AND tour_adults >= 1 AND NOT private AND NOT included_in_package AND unit_amount IS NOT NULL)
        )');

        Schema::create('facility_booking_children', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_booking_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('age');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE facility_booking_children ADD CONSTRAINT facility_booking_children_age_check CHECK (age <= 17)');
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_booking_children');
        DB::statement('ALTER TABLE facility_bookings DROP CONSTRAINT IF EXISTS facility_bookings_tour_check');

        Schema::table('facility_bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tour_rate_plan_id');
            $table->dropColumn('tour_adults');
        });
    }
};
