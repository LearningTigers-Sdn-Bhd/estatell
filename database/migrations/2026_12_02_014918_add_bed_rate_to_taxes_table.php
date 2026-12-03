<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A flat tax's amount for a dorm bed a night: null charges each bed like a room, 0 leaves dorm beds out. See
     * docs/06-catalogues/03-taxes.md#dorm-beds.
     */
    public function up(): void
    {
        Schema::table('taxes', function (Blueprint $table) {
            $table->decimal('bed_rate', 12, 2)->nullable()->after('rate');
        });

        DB::statement("ALTER TABLE taxes ADD CONSTRAINT taxes_bed_rate_check CHECK (bed_rate IS NULL OR (rate_type = 'flat' AND bed_rate >= 0))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE taxes DROP CONSTRAINT IF EXISTS taxes_bed_rate_check');

        Schema::table('taxes', function (Blueprint $table) {
            $table->dropColumn('bed_rate');
        });
    }
};
