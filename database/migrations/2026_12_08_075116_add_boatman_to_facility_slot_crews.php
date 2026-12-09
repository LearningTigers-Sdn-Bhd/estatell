<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A session's boatman: a second person beside the guide, from the same Guides list. A slot row now exists while a
 * guide, a boatman or a boat is set. See docs/33-facilities/06-guides-and-boats.md#data-model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facility_slot_crews', function (Blueprint $table) {
            $table->foreignId('facility_boatman_id')->nullable()->after('facility_guide_id')->constrained('facility_guides')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE facility_slot_crews DROP CONSTRAINT facility_slot_crews_someone_check');
        DB::statement('ALTER TABLE facility_slot_crews ADD CONSTRAINT facility_slot_crews_someone_check CHECK (facility_guide_id IS NOT NULL OR facility_boatman_id IS NOT NULL OR facility_boat_id IS NOT NULL)');
    }

    public function down(): void
    {
        DB::table('facility_slot_crews')->whereNull('facility_guide_id')->whereNull('facility_boat_id')->delete();
        DB::statement('ALTER TABLE facility_slot_crews DROP CONSTRAINT facility_slot_crews_someone_check');
        DB::statement('ALTER TABLE facility_slot_crews ADD CONSTRAINT facility_slot_crews_someone_check CHECK (facility_guide_id IS NOT NULL OR facility_boat_id IS NOT NULL)');

        Schema::table('facility_slot_crews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('facility_boatman_id');
        });
    }
};
