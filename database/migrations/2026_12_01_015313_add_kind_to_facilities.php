<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Facilities are either an activity (a tour or class with sessions) or a facility (something to rent). Existing rows
 * take their kind from how they are booked: by person becomes an activity, by item a facility. Staff move the few
 * that are wrong. See docs/33-facilities/07-activities.md#data-model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table): void {
            $table->string('kind', 20)->nullable()->after('booked_by');
        });

        DB::statement("UPDATE facilities SET kind = CASE WHEN booked_by = 'person' THEN 'activity' ELSE 'facility' END");

        DB::statement('ALTER TABLE facilities ALTER COLUMN kind SET NOT NULL');
        DB::statement("ALTER TABLE facilities ADD CONSTRAINT facilities_kind_check CHECK (kind IN ('activity', 'facility'))");
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
