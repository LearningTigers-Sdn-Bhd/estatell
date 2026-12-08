<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The own fields of a saved view, in the shape of `report_layout_columns`. No rows means the view follows the
     * property's fields, and its orientation is null then. See docs/12-reservations/18-list-views.md#phase-3-saved-views.
     */
    public function up(): void
    {
        Schema::table('reservation_views', function (Blueprint $table) {
            $table->string('orientation')->nullable();
        });

        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_orientation_check CHECK (orientation IS NULL OR orientation IN ('portrait', 'landscape'))");

        Schema::create('reservation_view_columns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_view_id')->constrained()->cascadeOnDelete();
            $table->string('column_key');
            $table->unsignedSmallInteger('position');
            $table->boolean('is_visible');
            $table->string('align')->nullable();

            $table->unique(['reservation_view_id', 'column_key']);
            $table->unique(['reservation_view_id', 'position']);
        });

        DB::statement("ALTER TABLE reservation_view_columns ADD CONSTRAINT reservation_view_columns_align_check CHECK (align IS NULL OR align IN ('left', 'center', 'right'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_view_columns');

        DB::statement('ALTER TABLE reservation_views DROP CONSTRAINT reservation_views_orientation_check');

        Schema::table('reservation_views', function (Blueprint $table) {
            $table->dropColumn('orientation');
        });
    }
};
