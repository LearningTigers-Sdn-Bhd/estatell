<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A trip: the stays of one booking across lodges, linked by `package_stays.package_group_id`. `trips.id` is that group id.
 * The trip lodge (`property_id`) is the lodge the trip was booked from, and its reservation is the lead. A stay can now be
 * a paid stay on its lodge's own rate plan (`stay`), next to the package seller and the 0.00 partner stays. Every existing
 * package booking becomes a trip with the seller as lead. See docs/09-packages/04-cross-property-packages.md#trips.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('lead_reservation_id')->unique()->constrained('reservations')->cascadeOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE package_stays DROP CONSTRAINT package_stays_role_check');
        DB::statement("ALTER TABLE package_stays ADD CONSTRAINT package_stays_role_check CHECK (role IN ('seller', 'partner', 'stay'))");

        DB::statement(<<<'SQL'
            INSERT INTO trips (id, property_id, lead_reservation_id, created_at, updated_at)
            SELECT DISTINCT ON (package_group_id) package_group_id, selling_property_id, selling_reservation_id, MIN(created_at) OVER (PARTITION BY package_group_id), NOW()
            FROM package_stays
            ORDER BY package_group_id, id
            SQL);
    }

    public function down(): void
    {
        DB::statement("DELETE FROM package_stays WHERE role = 'stay'");
        DB::statement('ALTER TABLE package_stays DROP CONSTRAINT package_stays_role_check');
        DB::statement("ALTER TABLE package_stays ADD CONSTRAINT package_stays_role_check CHECK (role IN ('seller', 'partner'))");
        Schema::dropIfExists('trips');
    }
};
