<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An activity says whether its sessions need a guide and a boat. The Activity Calendar shows the picks and warns about
 * missing crew by these. An activity that has ever had a guide (or a boat) picked starts with it needed.
 * See docs/33-facilities/07-activities.md#data-model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table): void {
            $table->boolean('needs_guide')->default(false)->after('kind');
            $table->boolean('needs_boat')->default(false)->after('needs_guide');
        });

        DB::statement("
            UPDATE facilities SET
                needs_guide = EXISTS (SELECT 1 FROM facility_slot_crews c WHERE c.facility_id = facilities.id AND c.facility_guide_id IS NOT NULL),
                needs_boat = EXISTS (SELECT 1 FROM facility_slot_crews c WHERE c.facility_id = facilities.id AND c.facility_boat_id IS NOT NULL)
            WHERE kind = 'activity'
        ");
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table): void {
            $table->dropColumn(['needs_guide', 'needs_boat']);
        });
    }
};
