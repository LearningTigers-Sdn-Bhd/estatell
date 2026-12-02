<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. See docs/36-unit-owners/02-data-model.md.
     */
    public function up(): void
    {
        Schema::table('unit_owners', function (Blueprint $table) {
            $table->string('kind', 20)->default('individual')->after('property_id');
            $table->string('identity_number', 30)->nullable()->after('name');
            $table->string('gender', 10)->nullable()->after('identity_number');
            $table->string('email', 255)->nullable()->after('phone');
            $table->string('address', 500)->nullable()->after('email');
            $table->string('registration_number', 40)->nullable()->after('address');
            $table->string('pic_name', 120)->nullable()->after('registration_number');
            $table->string('pic_identity_number', 30)->nullable()->after('pic_name');
            $table->string('pic_gender', 10)->nullable()->after('pic_identity_number');
            $table->string('pic_phone', 40)->nullable()->after('pic_gender');
            $table->string('pic_email', 255)->nullable()->after('pic_phone');
        });

        DB::statement("ALTER TABLE unit_owners ADD CONSTRAINT unit_owners_kind_check CHECK (kind IN ('individual', 'company'))");
        DB::statement("ALTER TABLE unit_owners ADD CONSTRAINT unit_owners_company_fields_check CHECK (kind = 'company' OR (registration_number IS NULL AND pic_name IS NULL AND pic_identity_number IS NULL AND pic_gender IS NULL AND pic_phone IS NULL AND pic_email IS NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE unit_owners DROP CONSTRAINT unit_owners_company_fields_check');
        DB::statement('ALTER TABLE unit_owners DROP CONSTRAINT unit_owners_kind_check');

        Schema::table('unit_owners', function (Blueprint $table) {
            $table->dropColumn(['kind', 'identity_number', 'gender', 'email', 'address', 'registration_number', 'pic_name', 'pic_identity_number', 'pic_gender', 'pic_phone', 'pic_email']);
        });
    }
};
