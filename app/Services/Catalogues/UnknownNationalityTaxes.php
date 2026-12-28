<?php

namespace App\Services\Catalogues;

use App\Models\Tax;
use App\Models\TransactionCode;
use Illuminate\Support\Collection;

/**
 * The taxes a charge that is not posted yet leaves out while the guest's nationality is missing: the ones with
 * **Foreign guests only** on, because nobody knows yet whether they apply. Every other tax still shows. It only serves
 * what staff and customers read (Scheduled rows and proformas). A posting never uses it: `TaxCalculator` still refuses
 * a charge with such a tax until the nationality is set. See docs/06-catalogues/03-taxes.md#missing-nationality.
 */
class UnknownNationalityTaxes
{
    /**
     * The taxes that can be worked out for the nationality: all of them when it is known.
     *
     * @param  Collection<int, Tax>  $taxes
     * @return Collection<int, Tax>
     */
    public function known(Collection $taxes, ?string $nationality): Collection
    {
        return filled($nationality) ? $taxes : $taxes->reject(fn (Tax $tax): bool => $tax->foreign_guests_only)->values();
    }

    /**
     * The names of the enabled taxes of a charge code that `known()` leaves out.
     *
     * @param  Collection<int, Tax>  $taxes  With `applicableTransactionCodes` loaded.
     * @return list<string>
     */
    public function leftOut(Collection $taxes, TransactionCode $code, ?string $nationality): array
    {
        if (filled($nationality)) {
            return [];
        }

        return array_values($taxes
            ->filter(fn (Tax $tax): bool => $tax->enabled && $tax->foreign_guests_only && $tax->applicableTransactionCodes->contains('id', $code->id))
            ->map(fn (Tax $tax): string => $tax->name)
            ->all());
    }

    /**
     * The different tax names left out of a list of Scheduled blocks.
     *
     * @param  list<array{taxesLeftOut: list<string>}>  $blocks
     * @return list<string>
     */
    public function names(array $blocks): array
    {
        return array_values(array_unique(array_merge(...array_column($blocks, 'taxesLeftOut'))));
    }

    /**
     * One note for each tax left out, as a customer document prints it.
     *
     * @param  list<array{taxesLeftOut: list<string>}>  $blocks
     * @return list<string>
     */
    public function notes(array $blocks): array
    {
        return array_map(fn (string $name): string => __(':tax not included: guest nationality missing.', ['tax' => $name]), $this->names($blocks));
    }
}
