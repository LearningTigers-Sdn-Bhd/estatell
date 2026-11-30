<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Boat sailings become runs: one real trip on one date, for boats now and vans next. The tables are renamed, so every id
 * and reference stays; each row gets the mode `boat`. See docs/24-transportation/07-transportation.md#data-migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('boat_sailings', 'transport_runs');
        Schema::rename('boat_sailing_crew', 'transport_run_crew');

        Schema::table('transport_runs', function (Blueprint $table) {
            $table->string('mode', 10)->default('boat')->after('property_id');
        });

        DB::statement('ALTER TABLE transport_runs ALTER COLUMN mode DROP DEFAULT');
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_mode_check CHECK (mode IN ('boat', 'road'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE transport_runs DROP CONSTRAINT transport_runs_mode_check');
        Schema::table('transport_runs', fn (Blueprint $table) => $table->dropColumn('mode'));

        Schema::rename('transport_run_crew', 'boat_sailing_crew');
        Schema::rename('transport_runs', 'boat_sailings');
    }
};
