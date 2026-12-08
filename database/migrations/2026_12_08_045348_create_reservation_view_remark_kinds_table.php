<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A saved view keeps more than one remark kind, like its statuses. The one kind of each view moves to the new table.
     * See docs/12-reservations/18-list-views.md#phase-3-saved-views.
     */
    public function up(): void
    {
        Schema::create('reservation_view_remark_kinds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_view_id')->constrained()->cascadeOnDelete();
            $table->string('kind');

            $table->unique(['reservation_view_id', 'kind']);
        });

        DB::statement("ALTER TABLE reservation_view_remark_kinds ADD CONSTRAINT reservation_view_remark_kinds_kind_check CHECK (kind IN ('housekeeping', 'dietary', 'package', 'payment'))");
        DB::statement('INSERT INTO reservation_view_remark_kinds (reservation_view_id, kind) SELECT id, remark_kind FROM reservation_views WHERE remark_kind IS NOT NULL');

        Schema::table('reservation_views', function (Blueprint $table) {
            $table->dropColumn('remark_kind');
        });
    }

    /**
     * A view with more than one kind keeps the first.
     */
    public function down(): void
    {
        Schema::table('reservation_views', function (Blueprint $table) {
            $table->string('remark_kind')->nullable();
        });

        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_remark_kind_check CHECK (remark_kind IS NULL OR remark_kind IN ('housekeeping', 'dietary', 'package', 'payment'))");
        DB::statement('UPDATE reservation_views SET remark_kind = (SELECT kind FROM reservation_view_remark_kinds WHERE reservation_view_id = reservation_views.id ORDER BY id LIMIT 1)');

        Schema::dropIfExists('reservation_view_remark_kinds');
    }
};
