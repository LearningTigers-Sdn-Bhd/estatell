<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Messages saved before the screens stopped naming the provider still name it.
 * See docs/21-channels/01-connections-and-feature-gate.md.
 */
return new class extends Migration
{
    private const array COLUMNS = [
        'channel_properties' => 'last_error',
        'channel_connections' => 'last_error',
        'channel_ari_changes' => 'last_error',
        'channel_booking_revisions' => 'error',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            DB::statement("UPDATE {$table} SET {$column} = replace(regexp_replace({$column}, '^Channex', 'The Channel Manager'), 'Channex', 'the Channel Manager') WHERE {$column} LIKE '%Channex%'");
        }

        DB::statement("UPDATE channel_alerts SET payload = jsonb_set(payload::jsonb, '{message}', to_jsonb(replace(regexp_replace(payload->>'message', '^Channex', 'The Channel Manager'), 'Channex', 'the Channel Manager'))) WHERE payload->>'message' LIKE '%Channex%'");
    }

    /**
     * The old wording is not needed again.
     */
    public function down(): void {}
};
