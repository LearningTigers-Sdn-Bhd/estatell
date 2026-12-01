<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Transport routes can be soft deleted. A deleted route frees its name, so the name index covers only routes that
     * are not deleted. See docs/soft-delete.md.
     */
    public function up(): void
    {
        Schema::table('transport_routes', function (Blueprint $table) {
            $table->softDeletes();
        });

        DB::statement('DROP INDEX transport_routes_property_mode_name_unique');
        DB::statement('CREATE UNIQUE INDEX transport_routes_property_mode_name_unique ON transport_routes (property_id, mode, lower(name)) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX transport_routes_property_mode_name_unique');
        DB::statement('CREATE UNIQUE INDEX transport_routes_property_mode_name_unique ON transport_routes (property_id, mode, lower(name))');

        Schema::table('transport_routes', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
