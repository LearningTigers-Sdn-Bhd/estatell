<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The header of the registration card. Existing properties start with Compact, close to the card's old one-line header.
     */
    public function up(): void
    {
        Schema::table('property_settings', function (Blueprint $table) {
            $table->string('registration_card_header')->default('compact');
        });

        DB::statement("ALTER TABLE property_settings ADD CONSTRAINT property_settings_registration_card_header_check CHECK (registration_card_header IN ('compact', 'normal'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE property_settings DROP CONSTRAINT property_settings_registration_card_header_check');

        Schema::table('property_settings', function (Blueprint $table) {
            $table->dropColumn('registration_card_header');
        });
    }
};
