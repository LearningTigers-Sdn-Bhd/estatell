<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Occupancy-based prices of a property: the switch, the tiers, and the plans and room types they count for. See
     * docs/08-rates/06-dynamic-rates.md.
     */
    public function up(): void
    {
        Schema::create('dynamic_rate_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('dynamic_rate_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dynamic_rate_setting_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('occupancy_from');
            $table->decimal('percent', 5, 2);
            $table->timestamps();

            $table->unique(['dynamic_rate_setting_id', 'occupancy_from']);
        });

        DB::statement('ALTER TABLE dynamic_rate_tiers ADD CONSTRAINT dynamic_rate_tiers_occupancy_check CHECK (occupancy_from BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE dynamic_rate_tiers ADD CONSTRAINT dynamic_rate_tiers_percent_check CHECK (percent > -100)');

        Schema::create('dynamic_rate_plans', function (Blueprint $table) {
            $table->foreignId('dynamic_rate_setting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rate_plan_id')->constrained()->cascadeOnDelete();

            $table->primary(['dynamic_rate_setting_id', 'rate_plan_id']);
            $table->index('rate_plan_id');
        });

        Schema::create('dynamic_rate_room_types', function (Blueprint $table) {
            $table->foreignId('dynamic_rate_setting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();

            $table->primary(['dynamic_rate_setting_id', 'room_type_id']);
            $table->index('room_type_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dynamic_rate_room_types');
        Schema::dropIfExists('dynamic_rate_plans');
        Schema::dropIfExists('dynamic_rate_tiers');
        Schema::dropIfExists('dynamic_rate_settings');
    }
};
