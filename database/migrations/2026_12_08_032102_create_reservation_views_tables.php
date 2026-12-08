<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Saved views of the reservations list. A built-in view has a row only once the property edits or hides it; no
     * row means the code default. See docs/12-reservations/18-list-views.md#phase-3-saved-views.
     */
    public function up(): void
    {
        Schema::create('reservation_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('builtin_key')->nullable();
            $table->string('name');
            $table->string('icon');
            $table->unsignedSmallInteger('position');
            $table->boolean('is_hidden')->default(false);
            $table->string('rule');
            $table->smallInteger('date_offset_days')->nullable();
            $table->unsignedSmallInteger('date_span_days')->nullable();
            $table->foreignId('booking_source_id')->nullable()->constrained('booking_sources')->nullOnDelete();
            $table->string('remark_kind')->nullable();
            $table->boolean('shows_everyone')->default(false);
            $table->string('sort');
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX reservation_views_property_builtin_unique ON reservation_views (property_id, builtin_key) WHERE builtin_key IS NOT NULL');
        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_builtin_key_check CHECK (builtin_key IS NULL OR builtin_key IN ('all', 'arrivals', 'departures', 'in_house', 'diet'))");
        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_rule_check CHECK (rule IN ('all', 'arrivals', 'departures', 'in_house'))");
        DB::statement("ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_remark_kind_check CHECK (remark_kind IS NULL OR remark_kind IN ('housekeeping', 'dietary', 'package', 'payment'))");
        DB::statement('ALTER TABLE reservation_views ADD CONSTRAINT reservation_views_date_span_days_check CHECK (date_span_days IS NULL OR date_span_days BETWEEN 1 AND 366)');

        Schema::create('reservation_view_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_view_id')->constrained()->cascadeOnDelete();
            $table->string('status');

            $table->unique(['reservation_view_id', 'status']);
        });

        DB::statement("ALTER TABLE reservation_view_statuses ADD CONSTRAINT reservation_view_statuses_status_check CHECK (status IN ('confirmed', 'in_house', 'completed', 'cancelled'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_view_statuses');
        Schema::dropIfExists('reservation_views');
    }
};
