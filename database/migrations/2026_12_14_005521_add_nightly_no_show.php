<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A no-show policy charges each missed night (`nightly`) in place of the first night. `unit_nights.no_show` marks a
     * night the guest missed, so a late check-in does not charge that night again as a room night.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE room_revenue_policies DROP CONSTRAINT room_revenue_policies_applies_to_check');
        DB::statement("ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_applies_to_check CHECK (applies_to IN ('first_night', 'whole_stay', 'unused_nights', 'one_charge', 'nightly'))");
        DB::table('room_revenue_policies')->where('code', 'no_show_revenue')->where('applies_to', 'first_night')->update(['applies_to' => 'nightly']);

        Schema::table('unit_nights', function (Blueprint $table) {
            $table->boolean('no_show')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('unit_nights', function (Blueprint $table) {
            $table->dropColumn('no_show');
        });

        DB::table('room_revenue_policies')->where('code', 'no_show_revenue')->where('applies_to', 'nightly')->update(['applies_to' => 'first_night']);
        DB::statement('ALTER TABLE room_revenue_policies DROP CONSTRAINT room_revenue_policies_applies_to_check');
        DB::statement("ALTER TABLE room_revenue_policies ADD CONSTRAINT room_revenue_policies_applies_to_check CHECK (applies_to IN ('first_night', 'whole_stay', 'unused_nights', 'one_charge'))");
    }
};
