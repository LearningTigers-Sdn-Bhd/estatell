<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Adds the Rose and High contrast theme packages. See docs/02-property/06-appearance.md.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE property_appearance_settings DROP CONSTRAINT property_appearance_settings_theme_package_check');
        DB::statement("ALTER TABLE property_appearance_settings ADD CONSTRAINT property_appearance_settings_theme_package_check CHECK (theme_package IN ('estatell', 'ocean', 'dusk', 'sand', 'mist', 'graphite', 'rose', 'high_contrast'))");
    }

    /**
     * Reverse the migrations. Rows on the new packages go back to the default first.
     */
    public function down(): void
    {
        DB::table('property_appearance_settings')->whereIn('theme_package', ['rose', 'high_contrast'])->update(['theme_package' => 'estatell']);
        DB::statement('ALTER TABLE property_appearance_settings DROP CONSTRAINT property_appearance_settings_theme_package_check');
        DB::statement("ALTER TABLE property_appearance_settings ADD CONSTRAINT property_appearance_settings_theme_package_check CHECK (theme_package IN ('estatell', 'ocean', 'dusk', 'sand', 'mist', 'graphite'))");
    }
};
