<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The activities a rate plan suggests on the booking form: a facility, the stay day it falls on (0 is the arrival
     * day) and an optional session. They only pre-fill the form; nothing is booked until staff confirm.
     * See docs/09-packages/03-package-activities.md.
     */
    public function up(): void
    {
        Schema::create('rate_plan_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rate_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('facility_id')->constrained()->restrictOnDelete();
            $table->foreignId('facility_session_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('day_offset')->default(0);
            $table->boolean('is_default_selected')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['rate_plan_id', 'position']);
        });

        DB::statement('ALTER TABLE rate_plan_activities ADD CONSTRAINT rate_plan_activities_day_offset_check CHECK (day_offset <= 60)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rate_plan_activities');
    }
};
