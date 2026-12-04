<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A road run may be a job: a van and driver going out without guests. It still has no departure and needs a leave time.
 * See docs/24-transportation/07-runs.md#jobs.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE transport_runs DROP CONSTRAINT transport_runs_road_check');
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_road_check CHECK (mode = 'boat' OR (transport_departure_id IS NULL AND leaves_at IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM transport_runs WHERE mode = 'road' AND kind = 'job'");
        DB::statement('ALTER TABLE transport_runs DROP CONSTRAINT transport_runs_road_check');
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_road_check CHECK (mode = 'boat' OR (kind = 'guests' AND transport_departure_id IS NULL AND leaves_at IS NOT NULL))");
    }
};
