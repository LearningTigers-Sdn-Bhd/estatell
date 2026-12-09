<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A road transfer can have up to five parts, each with its own route, time, charge and van, and a handover note. A boat
 * leg stays one part. Existing legs become part 1. See docs/24-transportation/11-multi-leg-transfers.md#schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->smallInteger('part')->default(1)->after('direction');
            $table->string('handover_note', 200)->nullable()->after('note');
        });

        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->dropUnique(['reservation_unit_id', 'mode', 'direction']);
            $table->unique(['reservation_unit_id', 'mode', 'direction', 'part']);
        });

        DB::statement('ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_part_check CHECK (part BETWEEN 1 AND 5)');
        DB::statement("ALTER TABLE unit_transport_legs ADD CONSTRAINT unit_transport_legs_boat_part_check CHECK (mode = 'road' OR (part = 1 AND handover_note IS NULL))");
    }

    public function down(): void
    {
        DB::statement('DELETE FROM unit_transport_legs WHERE part > 1');
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_boat_part_check');
        DB::statement('ALTER TABLE unit_transport_legs DROP CONSTRAINT unit_transport_legs_part_check');

        Schema::table('unit_transport_legs', function (Blueprint $table) {
            $table->dropUnique(['reservation_unit_id', 'mode', 'direction', 'part']);
            $table->unique(['reservation_unit_id', 'mode', 'direction']);
            $table->dropColumn(['part', 'handover_note']);
        });
    }
};
