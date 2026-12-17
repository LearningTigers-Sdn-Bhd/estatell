<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Activity trips: an activity that needs a van (`needs_van`) has its booked sessions on the Transfers page, and a session
 * put on a van is a road run of kind `activity` that names the session (`facility_id`, `date`, `slot_starts_at`,
 * `slot_ends_at`). One van run per session. See docs/24-transportation/12-activity-trips.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table): void {
            $table->boolean('needs_van')->default(false)->after('needs_boat');
        });

        Schema::table('transport_runs', function (Blueprint $table): void {
            $table->foreignId('facility_id')->nullable()->after('kind')->constrained()->cascadeOnDelete();
            $table->time('slot_starts_at')->nullable()->after('facility_id');
            $table->time('slot_ends_at')->nullable()->after('slot_starts_at');
        });

        DB::statement('ALTER TABLE transport_runs DROP CONSTRAINT boat_sailings_kind_check');
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT boat_sailings_kind_check CHECK (kind IN ('guests', 'job', 'activity'))");
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT transport_runs_activity_check CHECK ((kind = 'activity') = (facility_id IS NOT NULL) AND (kind <> 'activity' OR (mode = 'road' AND slot_starts_at IS NOT NULL AND slot_ends_at IS NOT NULL)))");
        DB::statement("CREATE UNIQUE INDEX transport_runs_activity_slot_unique ON transport_runs (facility_id, date, slot_starts_at, slot_ends_at) WHERE kind = 'activity'");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM transport_runs WHERE kind = 'activity'");
        DB::statement('DROP INDEX transport_runs_activity_slot_unique');
        DB::statement('ALTER TABLE transport_runs DROP CONSTRAINT transport_runs_activity_check');
        DB::statement('ALTER TABLE transport_runs DROP CONSTRAINT boat_sailings_kind_check');
        DB::statement("ALTER TABLE transport_runs ADD CONSTRAINT boat_sailings_kind_check CHECK (kind IN ('guests', 'job'))");

        Schema::table('transport_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('facility_id');
            $table->dropColumn(['slot_starts_at', 'slot_ends_at']);
        });

        Schema::table('facilities', function (Blueprint $table): void {
            $table->dropColumn('needs_van');
        });
    }
};
