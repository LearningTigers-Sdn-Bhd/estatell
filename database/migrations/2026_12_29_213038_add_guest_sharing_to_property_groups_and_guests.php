<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Guest sharing, on for every group, and the key that linked guests of one group have in common. No guest is linked
     * here. See docs/11-guests/06-shared-profiles.md.
     */
    public function up(): void
    {
        Schema::table('property_groups', function (Blueprint $table) {
            $table->boolean('share_guest_profiles')->default(true);
        });

        Schema::table('guests', function (Blueprint $table) {
            $table->uuid('shared_key')->nullable()->index();
        });

        DB::statement('CREATE UNIQUE INDEX guests_property_shared_key_unique ON guests (property_id, shared_key) WHERE shared_key IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->dropColumn('shared_key');
        });

        Schema::table('property_groups', function (Blueprint $table) {
            $table->dropColumn('share_guest_profiles');
        });
    }
};
