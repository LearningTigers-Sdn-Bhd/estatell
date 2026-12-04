<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How a property's staff app looks. No row means the defaults, so nothing is seeded.
     * See docs/02-property/06-appearance.md.
     */
    public function up(): void
    {
        Schema::create('property_appearance_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('theme_package')->default('estatell');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE property_appearance_settings ADD CONSTRAINT property_appearance_settings_theme_package_check CHECK (theme_package IN ('estatell', 'ocean', 'dusk', 'sand', 'mist', 'graphite', 'rose', 'high_contrast'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('property_appearance_settings');
    }
};
