<?php

use App\Actions\Catalogues\SeedTransactionCodes;
use App\Enums\SystemTransactionCode;
use App\Models\Property;
use App\Services\Property\CountryProfiles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the Trip settlement system code (`trip_settlement`) to every property. Settle trip to City ledger moves each
 * other stay's balance to the lead's folio with a pair of payment lines on it; each lodge maps it to an inter-lodge
 * account. The seed action adds only the codes a property lacks. See
 * docs/09-packages/04-cross-property-packages.md#agent-trips.
 */
return new class extends Migration
{
    public function up(): void
    {
        $seed = app(SeedTransactionCodes::class);

        Property::query()->lazyById()->each(function (Property $property) use ($seed): void {
            $seed($property, CountryProfiles::for((string) $property->country_code));
        });
    }

    public function down(): void
    {
        DB::table('transaction_codes')
            ->where('system_key', SystemTransactionCode::TripSettlement->value)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('folio_lines')->whereColumn('folio_lines.transaction_code_id', 'transaction_codes.id'))
            ->delete();
    }
};
