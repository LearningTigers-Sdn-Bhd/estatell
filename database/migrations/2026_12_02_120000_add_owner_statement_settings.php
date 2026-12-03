<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_settings', function (Blueprint $table): void {
            $table->string('owner_revenue_base')->default('before_ota');
            $table->decimal('owner_default_share_percent', 5, 2)->default(70);
        });

        Schema::table('booking_sources', function (Blueprint $table): void {
            $table->decimal('ota_commission_percent', 5, 2)->default(0);
        });

        Schema::table('room_owner_contracts', function (Blueprint $table): void {
            $table->decimal('owner_share_percent', 5, 2)->nullable();
        });

        DB::statement(<<<'SQL'
            UPDATE room_owner_contracts AS contracts
            SET owner_share_percent = COALESCE(
                (SELECT owner_default_share_percent FROM property_settings
                 WHERE property_id = contracts.property_id),
                70
            )
            SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE property_settings
                ADD CONSTRAINT property_settings_owner_revenue_base_check CHECK (owner_revenue_base IN ('before_ota', 'after_ota')),
                ADD CONSTRAINT property_settings_owner_default_share_percent_check CHECK (owner_default_share_percent BETWEEN 0 AND 100)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE booking_sources
                ADD CONSTRAINT booking_sources_ota_commission_percent_check CHECK (ota_commission_percent BETWEEN 0 AND 100),
                ADD CONSTRAINT booking_sources_ota_commission_type_check CHECK (type = 'ota' OR ota_commission_percent = 0)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE room_owner_contracts
                ALTER COLUMN owner_share_percent SET NOT NULL,
                ADD CONSTRAINT room_owner_contracts_owner_share_percent_check CHECK (owner_share_percent BETWEEN 0 AND 100)
            SQL);
    }

    public function down(): void
    {
        Schema::table('room_owner_contracts', fn (Blueprint $table) => $table->dropColumn('owner_share_percent'));
        Schema::table('booking_sources', fn (Blueprint $table) => $table->dropColumn('ota_commission_percent'));
        Schema::table('property_settings', fn (Blueprint $table) => $table->dropColumn(['owner_revenue_base', 'owner_default_share_percent']));
    }
};
