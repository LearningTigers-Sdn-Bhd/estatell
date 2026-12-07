<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-guest package rules from price sheets that price a solo traveller and a lone child in percent, and a room by its
     * fewest guests (Sukau Greenview, 2027–2028):
     *
     * - `single_supplement_percent`: a lone adult pays this percent of the room type's adult price on top, in place of the
     *   flat `single_supplement`.
     * - `bed_single_supplement_percent`: a guest who books one bed alone pays this percent of the bed price on top.
     * - `child_with_one_adult_pays_adult`: one adult with a child: the child pays the adult price.
     * - `package_prices.min_guests`: the fewest paying guests in one room for the row's price (a family room for 3).
     *
     * See docs/09-packages/02-package-prices.md#solo-travellers-and-room-minimums.
     */
    public function up(): void
    {
        Schema::table('rate_plans', function (Blueprint $table) {
            $table->decimal('single_supplement_percent', 5, 2)->nullable()->after('single_supplement');
            $table->decimal('bed_single_supplement_percent', 5, 2)->nullable()->after('single_supplement_percent');
            $table->boolean('child_with_one_adult_pays_adult')->default(false)->after('bed_single_supplement_percent');
        });

        DB::statement('ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_supplement_percent_check CHECK ((single_supplement_percent IS NULL OR single_supplement_percent BETWEEN 0 AND 500) AND (bed_single_supplement_percent IS NULL OR bed_single_supplement_percent BETWEEN 0 AND 500))');

        Schema::table('package_prices', function (Blueprint $table) {
            $table->unsignedSmallInteger('min_guests')->nullable()->after('max_pax');
        });

        DB::statement('ALTER TABLE package_prices ADD CONSTRAINT package_prices_min_guests_check CHECK (min_guests IS NULL OR min_guests BETWEEN 1 AND 99)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE package_prices DROP CONSTRAINT IF EXISTS package_prices_min_guests_check');
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT IF EXISTS rate_plans_supplement_percent_check');

        Schema::table('package_prices', function (Blueprint $table) {
            $table->dropColumn('min_guests');
        });

        Schema::table('rate_plans', function (Blueprint $table) {
            $table->dropColumn(['single_supplement_percent', 'bed_single_supplement_percent', 'child_with_one_adult_pays_adult']);
        });
    }
};
