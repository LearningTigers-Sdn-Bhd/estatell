<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A package price can hold parts, each on its own charge item with its own taxes:
     *
     * - `rate_plan_parts`: the parts of a package, and what each takes of the flat single supplement.
     * - `package_price_part_amounts`: what a part takes of one price row, for an adult (or bed or room) and each age group.
     * - `booked_price_parts`: the split of one booked night or tour. A part is `amount` of `of_amount`, so a price changed
     *   later keeps the proportion.
     * - `rate_plans.split_policy_fees`: cancellation, no-show and early departure fees of the package split the same way.
     *
     * See docs/09-packages/06-price-parts.md.
     */
    public function up(): void
    {
        Schema::table('rate_plans', function (Blueprint $table) {
            $table->boolean('split_policy_fees')->default(false)->after('child_with_one_adult_pays_adult');
        });

        Schema::create('rate_plan_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('charge_item_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->decimal('single_supplement_amount', 12, 2)->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE rate_plan_parts ADD CONSTRAINT rate_plan_parts_amount_check CHECK (single_supplement_amount >= 0)');

        Schema::create('package_price_part_amounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_price_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rate_plan_part_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_age_group_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['package_price_id', 'rate_plan_part_id', 'property_age_group_id'], 'package_price_part_amounts_unique')->nullsNotDistinct();
        });

        DB::statement('ALTER TABLE package_price_part_amounts ADD CONSTRAINT package_price_part_amounts_amount_check CHECK (amount >= 0)');

        Schema::create('booked_price_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_night_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('facility_booking_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('rate_plan_part_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('charge_item_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->decimal('amount', 12, 2);
            $table->decimal('of_amount', 12, 2);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index('unit_night_id');
            $table->index('facility_booking_id');
        });

        DB::statement('ALTER TABLE booked_price_parts ADD CONSTRAINT booked_price_parts_owner_check CHECK (num_nonnulls(unit_night_id, facility_booking_id) = 1)');
        DB::statement('ALTER TABLE booked_price_parts ADD CONSTRAINT booked_price_parts_amount_check CHECK (amount >= 0 AND amount <= of_amount)');
    }

    public function down(): void
    {
        Schema::dropIfExists('booked_price_parts');
        Schema::dropIfExists('package_price_part_amounts');
        Schema::dropIfExists('rate_plan_parts');

        Schema::table('rate_plans', function (Blueprint $table) {
            $table->dropColumn('split_policy_fees');
        });
    }
};
