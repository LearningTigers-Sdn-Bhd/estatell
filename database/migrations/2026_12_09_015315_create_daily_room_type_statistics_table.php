<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('daily_room_type_statistics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->date('business_date');
            $table->foreignId('room_type_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('available');
            $table->unsignedInteger('sold');
            $table->timestamps();

            $table->unique(['property_id', 'business_date', 'room_type_id'], 'daily_room_type_statistics_property_date_type_unique');
            $table->index('room_type_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_room_type_statistics');
    }
};
