<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A package price row can be for a range of paying guests (2 pax, 3–5 pax), and can carry its own child amounts by
     * age group. See docs/09-packages/02-package-prices.md#pax-tiers.
     */
    public function up(): void
    {
        Schema::table('package_prices', function (Blueprint $table) {
            $table->unsignedSmallInteger('min_pax')->nullable()->after('arrival_to');
            $table->unsignedSmallInteger('max_pax')->nullable()->after('min_pax');
        });

        DB::statement('ALTER TABLE package_prices ADD CONSTRAINT package_prices_pax_check CHECK ((min_pax IS NULL OR min_pax BETWEEN 1 AND 99) AND (max_pax IS NULL OR max_pax BETWEEN 1 AND 99) AND (min_pax IS NULL OR max_pax IS NULL OR min_pax <= max_pax))');

        Schema::create('package_price_child_amounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_price_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_age_group_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['package_price_id', 'property_age_group_id']);
        });

        DB::statement('ALTER TABLE package_price_child_amounts ADD CONSTRAINT package_price_child_amounts_amount_check CHECK (amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('package_price_child_amounts');

        DB::statement('ALTER TABLE package_prices DROP CONSTRAINT IF EXISTS package_prices_pax_check');

        Schema::table('package_prices', function (Blueprint $table) {
            $table->dropColumn(['min_pax', 'max_pax']);
        });
    }
};
