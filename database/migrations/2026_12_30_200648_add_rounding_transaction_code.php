<?php

use App\Actions\Catalogues\SeedTransactionCodes;
use App\Enums\SystemTransactionCode;
use App\Models\Property;
use App\Services\Property\CountryProfiles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the Rounding system code (`rounding`) to every property. Post rounding uses it to clear the last few sen of a
 * folio. The seed action adds only the codes a property lacks. See docs/13-folio/10-rounding.md.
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
            ->where('system_key', SystemTransactionCode::Rounding->value)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('folio_lines')->whereColumn('folio_lines.transaction_code_id', 'transaction_codes.id'))
            ->delete();
    }
};
