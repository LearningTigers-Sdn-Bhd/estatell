<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Fill `property_code` on saved night audit notifications, from their audit's property, so the in-app list can
     * check that the user may still open that property. See docs/04-notifications/05-in-app-notifications.md.
     */
    public function up(): void
    {
        DB::statement(<<<'SQL'
            UPDATE notifications
            SET data = notifications.data || jsonb_build_object('property_code', properties.code)
            FROM night_audits
            JOIN properties ON properties.id = night_audits.property_id
            WHERE notifications.data->>'type' IN ('night_audit_completed', 'night_audit_exceptions', 'night_audit_failed')
              AND notifications.data->>'property_code' IS NULL
              AND notifications.data->>'night_audit_id' ~ '^[0-9]+$'
              AND (notifications.data->>'night_audit_id')::bigint = night_audits.id
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // New night audit notifications save the code too, so the filled rows cannot be told apart and stay.
    }
};
