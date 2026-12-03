<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A booking that is part of the guest's package: it holds the seats and shows on the manifest, but posts no charge,
     * because the plan's inclusion already carries the revenue. It never has a price.
     * See docs/33-facilities/04-facility-bookings.md#in-package.
     */
    public function up(): void
    {
        Schema::table('facility_bookings', function (Blueprint $table) {
            $table->boolean('included_in_package')->default(false)->after('unit_amount');
        });

        DB::statement('ALTER TABLE facility_bookings ADD CONSTRAINT facility_bookings_package_price_check CHECK (NOT included_in_package OR unit_amount IS NULL)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE facility_bookings DROP CONSTRAINT facility_bookings_package_price_check');

        Schema::table('facility_bookings', function (Blueprint $table) {
            $table->dropColumn('included_in_package');
        });
    }
};
