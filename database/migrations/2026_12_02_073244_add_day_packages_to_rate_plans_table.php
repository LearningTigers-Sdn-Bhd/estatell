<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A day package: a package plan of 0 nights (a day tour, such as Tanini's TK04 or TK07). It has no room type, so its
     * price rows have none, and it may name the facility whose places it takes (the boat or van). See
     * docs/09-packages/05-day-packages.md.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT rate_plans_package_check');
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_package_check CHECK (
            (pricing_basis = 'package' AND fixed_nights IS NOT NULL AND fixed_nights BETWEEN 0 AND 30 AND package_unit IS NOT NULL AND package_unit IN ('per_guest', 'per_room'))
            OR (pricing_basis <> 'package' AND fixed_nights IS NULL AND package_unit IS NULL)
        )");

        Schema::table('rate_plans', function (Blueprint $table) {
            $table->foreignId('tour_facility_id')->nullable()->after('drop_out_pricing')->constrained('facilities')->nullOnDelete();
        });

        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_tour_facility_check CHECK (tour_facility_id IS NULL OR (pricing_basis = 'package' AND fixed_nights = 0))");

        Schema::table('package_prices', function (Blueprint $table) {
            $table->foreignId('room_type_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT IF EXISTS rate_plans_tour_facility_check');

        Schema::table('rate_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tour_facility_id');
        });

        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT rate_plans_package_check');
        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_package_check CHECK (
            (pricing_basis = 'package' AND fixed_nights IS NOT NULL AND fixed_nights BETWEEN 1 AND 30 AND package_unit IS NOT NULL AND package_unit IN ('per_guest', 'per_room'))
            OR (pricing_basis <> 'package' AND fixed_nights IS NULL AND package_unit IS NULL)
        )");
    }
};
