<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_nearby_places', function (Blueprint $table) {
            $table->decimal('road_distance_km', 7, 2)->nullable();
        });

        DB::statement('ALTER TABLE property_nearby_places ADD CONSTRAINT property_nearby_places_road_distance_km_check CHECK (road_distance_km >= 0)');
    }

    public function down(): void
    {
        Schema::table('property_nearby_places', function (Blueprint $table) {
            $table->dropColumn('road_distance_km');
        });
    }
};
