<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The price of Channel Manager only: a platform default (no property) and a price for one property, each from a start
 * date, never edited. Any part may be zero: a monthly fee, the rooms it covers and a fee for each room above them, and a
 * share of each OTA booking. The monthly charge is a new `plan_fee` ledger entry with no reservation.
 * See docs/30-commission-fees/07-channel-manager-only-price.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('channel_manager_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('effective_from');
            $table->decimal('monthly_fee', 12, 2)->default(0);
            $table->unsignedInteger('included_rooms')->nullable();
            $table->decimal('extra_room_fee', 12, 2)->default(0);
            $table->decimal('booking_percent', 5, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX channel_manager_prices_platform_unique ON channel_manager_prices (effective_from) WHERE property_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX channel_manager_prices_property_unique ON channel_manager_prices (property_id, effective_from) WHERE property_id IS NOT NULL');
        DB::statement('ALTER TABLE channel_manager_prices ADD CONSTRAINT channel_manager_prices_amounts_check CHECK (monthly_fee >= 0 AND extra_room_fee >= 0 AND booking_percent >= 0 AND booking_percent <= 100)');

        DB::statement('ALTER TABLE commission_entries DROP CONSTRAINT commission_entries_type_check');
        DB::statement("ALTER TABLE commission_entries ADD CONSTRAINT commission_entries_type_check CHECK (type IN ('collected', 'refunded', 'refund_fee', 'commission', 'adjustment', 'carried_forward', 'plan_fee'))");
        DB::statement("ALTER TABLE commission_entries ADD CONSTRAINT commission_entries_plan_fee_check CHECK (type <> 'plan_fee' OR (service IS NOT NULL AND reservation_id IS NULL AND reason IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE commission_entries DROP CONSTRAINT IF EXISTS commission_entries_plan_fee_check');
        DB::statement('ALTER TABLE commission_entries DROP CONSTRAINT commission_entries_type_check');
        DB::statement("ALTER TABLE commission_entries ADD CONSTRAINT commission_entries_type_check CHECK (type IN ('collected', 'refunded', 'refund_fee', 'commission', 'adjustment', 'carried_forward'))");
        Schema::dropIfExists('channel_manager_prices');
    }
};
