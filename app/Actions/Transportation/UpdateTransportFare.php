<?php

namespace App\Actions\Transportation;

use App\Actions\Catalogues\UpdateChargeItem;
use App\Enums\TransactionCategory;
use App\Models\ChargeItem;
use App\Models\User;
use App\Services\Transportation\TransportFares;
use Illuminate\Support\Facades\DB;

class UpdateTransportFare
{
    public function __construct(
        private UpdateChargeItem $updateChargeItem,
        private TransportFares $fares,
    ) {}

    /**
     * Save a fare. The code changes when `code` is sent (the fare Sheet); the description stays as it is; the fare's own rules (Transport, no automatic add)
     * are fixed here, and the unit is one of the two a fare can have. Without `child_prices` the child rows are kept, as the Available switch sends none.
     *
     * Refused, and nothing is saved or logged, when `active` is turned off while an available departure or route uses
     * the fare. The row lock holds the departures and routes that use it, so one cannot switch on in between. Returns false
     * for that refusal (`fare_in_use`).
     *
     * @param  array<string, mixed>  $attributes  Validated fields: `name`, `charging_unit`, `default_amount`, `allow_override`, `tax_ids`, and `code`, `active` and `child_prices` when sent. Without `active` the fare keeps its state.
     */
    public function __invoke(User $actor, ChargeItem $chargeItem, array $attributes): bool
    {
        return DB::transaction(function () use ($actor, $chargeItem, $attributes): bool {
            $chargeItem = ChargeItem::query()->lockForUpdate()->findOrFail($chargeItem->id);

            $active = $attributes['active'] ?? $chargeItem->active;

            if (! $active && $this->fares->isUsedByAvailable($chargeItem, lock: true)) {
                return false;
            }

            return ($this->updateChargeItem)($actor, $chargeItem, [
                'name' => $attributes['name'],
                'code' => $attributes['code'] ?? $chargeItem->transactionCode->code,
                'category' => TransactionCategory::Transport,
                'description' => $chargeItem->description,
                'default_amount' => $attributes['default_amount'],
                'charging_unit' => $attributes['charging_unit'],
                'allow_override' => $attributes['allow_override'],
                'active' => $active,
                'auto_add' => false,
                'tax_ids' => $attributes['tax_ids'],
                'child_prices' => $attributes['child_prices'] ?? null,
            ]);
        });
    }
}
