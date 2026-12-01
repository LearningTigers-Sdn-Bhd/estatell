<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Activity guides and boats and transport crew can be soft deleted. A deleted row frees its name, so the name
     * indexes cover only rows that are not deleted. See docs/soft-delete.md.
     */
    public function up(): void
    {
        foreach (['facility_guides', 'facility_boats', 'transport_crew'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->softDeletes();
            });

            DB::statement("DROP INDEX {$table}_property_name_unique");
            DB::statement("CREATE UNIQUE INDEX {$table}_property_name_unique ON {$table} (property_id, lower(name)) WHERE deleted_at IS NULL");
        }
    }

    public function down(): void
    {
        foreach (['facility_guides', 'facility_boats', 'transport_crew'] as $table) {
            DB::statement("DROP INDEX {$table}_property_name_unique");
            DB::statement("CREATE UNIQUE INDEX {$table}_property_name_unique ON {$table} (property_id, lower(name))");

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropSoftDeletes();
            });
        }
    }
};
