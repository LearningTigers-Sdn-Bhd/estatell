<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Archiving and merging a guest left the tax number and the state code on the closed profile. A merged guest's number goes to the kept
 * guest when that one has none and is not archived, as in a merge today. Then the closed profiles lose
 * both. A state code is not moved, because it could end up in another address.
 * See docs/11-guests/04-privacy.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        // When several guests were merged into one, the oldest profile's number is used.
        DB::statement(<<<'SQL'
            UPDATE guests AS kept
            SET tin = merged.tin
            FROM (
                SELECT DISTINCT ON (merged_into_id) merged_into_id, tin
                FROM guests
                WHERE merged_into_id IS NOT NULL AND anonymized_at IS NULL AND tin <> ''
                ORDER BY merged_into_id, id
            ) AS merged
            WHERE kept.id = merged.merged_into_id
                AND kept.anonymized_at IS NULL
                AND kept.merged_into_id IS NULL
                AND (kept.tin IS NULL OR kept.tin = '')
            SQL);

        DB::table('guests')
            ->where(fn ($query) => $query->whereNotNull('anonymized_at')->orWhereNotNull('merged_into_id'))
            ->where(fn ($query) => $query->whereNotNull('tin')->orWhereNotNull('state_code'))
            ->update(['tin' => null, 'state_code' => null]);
    }

    public function down(): void
    {
        // The cleared numbers are personal data and are not kept.
    }
};
