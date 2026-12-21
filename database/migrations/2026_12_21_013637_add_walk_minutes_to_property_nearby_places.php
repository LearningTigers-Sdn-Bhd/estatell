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
            $table->unsignedSmallInteger('walk_minutes')->nullable();
        });

        DB::statement('ALTER TABLE property_nearby_places ADD CONSTRAINT property_nearby_places_walk_minutes_check CHECK (walk_minutes > 0)');
    }

    public function down(): void
    {
        Schema::table('property_nearby_places', function (Blueprint $table) {
            $table->dropColumn('walk_minutes');
        });
    }
};
