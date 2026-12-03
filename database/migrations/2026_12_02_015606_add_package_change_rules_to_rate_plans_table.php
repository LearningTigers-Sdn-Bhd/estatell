<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rules of a package for changes after booking: the rate plans that price nights added beyond the package, for a
     * room (`extra_night_rate_plan_id`) and for a dorm bed (`extra_bed_night_rate_plan_id`), and what the price does when guests drop out (`drop_out_pricing`, null keeps the
     * price). See
     * docs/09-packages/02-package-prices.md#changes-after-booking.
     */
    public function up(): void
    {
        Schema::table('rate_plans', function (Blueprint $table) {
            $table->foreignId('extra_night_rate_plan_id')->nullable()->after('package_unit')->constrained('rate_plans')->nullOnDelete();
            $table->foreignId('extra_bed_night_rate_plan_id')->nullable()->after('extra_night_rate_plan_id')->constrained('rate_plans')->nullOnDelete();
            $table->string('drop_out_pricing', 20)->nullable()->after('extra_bed_night_rate_plan_id');
        });

        DB::statement("ALTER TABLE rate_plans ADD CONSTRAINT rate_plans_package_changes_check CHECK (
            (drop_out_pricing IS NULL OR drop_out_pricing IN ('keep_price', 'reprice'))
            AND (pricing_basis = 'package' OR (drop_out_pricing IS NULL AND extra_night_rate_plan_id IS NULL AND extra_bed_night_rate_plan_id IS NULL))
            AND (extra_night_rate_plan_id IS NULL OR extra_night_rate_plan_id <> id)
            AND (extra_bed_night_rate_plan_id IS NULL OR extra_bed_night_rate_plan_id <> id)
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE rate_plans DROP CONSTRAINT IF EXISTS rate_plans_package_changes_check');

        Schema::table('rate_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('extra_night_rate_plan_id');
            $table->dropConstrainedForeignId('extra_bed_night_rate_plan_id');
            $table->dropColumn('drop_out_pricing');
        });
    }
};
