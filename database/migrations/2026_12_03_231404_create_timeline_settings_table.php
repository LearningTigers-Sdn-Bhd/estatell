<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Timeline choices every staff member of a property shares. No row means the defaults, so nothing is seeded.
     * See docs/18-front-desk/03-stay-view.md#timeline-settings.
     */
    public function up(): void
    {
        Schema::create('timeline_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('occupancy_position')->default('bottom');
            $table->foreignId('default_rate_plan_id')->nullable()->constrained('rate_plans')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE timeline_settings ADD CONSTRAINT timeline_settings_occupancy_position_check CHECK (occupancy_position IN ('top', 'bottom'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('timeline_settings');
    }
};
