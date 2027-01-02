<?php

namespace App\Data\Rates;

use App\Models\ChargeItem;
use App\Models\Tax;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/** A charge item a price part can use, with the names of its taxes: they decide how the part is taxed. */
class PricePartChargeItemData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $active,
        /** Its enabled taxes, or "No tax". */
        public string $taxes,
    ) {}

    /**
     * @param  Collection<int, Tax>  $taxes  The property's enabled taxes with `applicableTransactionCodes` loaded.
     */
    public static function fromModel(ChargeItem $item, Collection $taxes): self
    {
        $names = $taxes->filter(fn (Tax $tax): bool => $tax->applicableTransactionCodes->contains('id', $item->transaction_code_id))->pluck('name');

        return new self($item->id, $item->name, $item->active, $names->isEmpty() ? __('No tax') : $names->implode(', '));
    }
}
