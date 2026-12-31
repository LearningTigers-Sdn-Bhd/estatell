<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One payment for a trip is a row at each lodge, and the rows share one receipt number from the trip lodge. `trip_id`
 * marks them, so a trip can have the same number twice at one lodge (a trip that returns there). Every other receipt
 * number stays unique in its property. Payments made before keep their own numbers and no trip.
 * See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignUuid('trip_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->dropUnique(['property_id', 'receipt_number']);
        });

        DB::statement('CREATE UNIQUE INDEX payments_property_receipt_unique ON payments (property_id, receipt_number) WHERE trip_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX payments_trip_folio_receipt_unique ON payments (folio_id, receipt_number) WHERE trip_id IS NOT NULL');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_trip_receipt_check CHECK (trip_id IS NULL OR receipt_number IS NOT NULL)');
    }

    /**
     * Restore the old rule. It fails when a trip payment has two rows with one number at a lodge.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_trip_receipt_check');
        DB::statement('DROP INDEX payments_trip_folio_receipt_unique');
        DB::statement('DROP INDEX payments_property_receipt_unique');

        Schema::table('payments', function (Blueprint $table) {
            $table->unique(['property_id', 'receipt_number']);
            $table->dropConstrainedForeignId('trip_id');
        });
    }
};
