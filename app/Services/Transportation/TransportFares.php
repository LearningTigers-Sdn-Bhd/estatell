<?php

namespace App\Services\Transportation;

use App\Data\Catalogues\ChargeItemTaxData;
use App\Data\Property\CurrencyData;
use App\Data\Transportation\TransportFareAgeGroupData;
use App\Enums\AgeBandPricing;
use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\Tax;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads the property's fares and where they are used. A fare is a Transport charge item charged per guest or once per
 * trip. Reads only; the Actions decide what to do with the answers. See docs/24-transportation/07-transportation.md#fares.
 */
class TransportFares
{
    /** The two units a fare can have. */
    public const array UNITS = [ChargingUnit::PerGuest, ChargingUnit::PerItem];

    /**
     * Every fare of the property, available or not.
     *
     * @return Builder<ChargeItem>
     */
    public function query(Property $property): Builder
    {
        return ChargeItem::query()
            ->where('property_id', $property->id)
            ->whereHas('transactionCode', fn (Builder $query) => $query->where('category', TransactionCategory::Transport->value))
            ->whereIn('charging_unit', array_map(fn (ChargingUnit $unit): string => $unit->value, self::UNITS));
    }

    /** Whether the charge item is a fare of this unit that a picker can offer: available, priced and never added by itself. */
    public function fits(ChargeItem $chargeItem, ChargingUnit $unit): bool
    {
        return $this->notFareReason($chargeItem, $unit) === null;
    }

    /**
     * Why a price field's item is not a fare of the field's unit, for the warning under the field, or null when it is one.
     * Needs the item's transaction code.
     */
    public function notFareReason(ChargeItem $chargeItem, ChargingUnit $unit): ?string
    {
        $why = match (true) {
            $chargeItem->transactionCode?->category !== TransactionCategory::Transport => __(':name is not a transport charge', ['name' => $chargeItem->name]),
            $chargeItem->charging_unit !== $unit => __(':name is charged :unit', ['name' => $chargeItem->name, 'unit' => mb_strtolower(self::unitLabel($chargeItem->charging_unit))]),
            ! $chargeItem->active => __(':name is unavailable', ['name' => $chargeItem->name]),
            $chargeItem->auto_add => __(':name is added to every new booking', ['name' => $chargeItem->name]),
            $chargeItem->default_amount === null => __(':name has no fixed price', ['name' => $chargeItem->name]),
            default => null,
        };

        return $why === null ? null : __(':why, so it isn\'t a fare. Pick a fare or create one.', ['why' => $why]);
    }

    /** "Per guest", or "Once per trip" for a per item fare. */
    public static function unitLabel(ChargingUnit $unit): string
    {
        return $unit === ChargingUnit::PerItem ? __('Once per trip') : $unit->label();
    }

    /**
     * What the fare Sheet needs besides the fare: the property's age groups and taxes, the child pricings, the two units
     * and the currency. The Fares tab and a route page both open the Sheet.
     *
     * @return array{ageGroups: list<TransportFareAgeGroupData>, taxes: list<ChargeItemTaxData>, pricings: list<array{value: string, label: string}>, units: list<array{value: string, label: string}>, currency: CurrencyData}
     */
    public function sheetProps(Property $property): array
    {
        return [
            'ageGroups' => array_values($property->ageGroups()->ordered()->get()
                ->map(fn (PropertyAgeGroup $ageGroup): TransportFareAgeGroupData => TransportFareAgeGroupData::fromModel($ageGroup))
                ->all()),
            'taxes' => array_values($property->taxes()
                ->orderByDesc('enabled')
                ->orderBy('name')
                ->get()
                ->map(fn (Tax $tax): ChargeItemTaxData => ChargeItemTaxData::fromModel($tax))
                ->all()),
            'pricings' => AgeBandPricing::options(),
            'units' => array_map(fn (ChargingUnit $unit): array => ['value' => $unit->value, 'label' => self::unitLabel($unit)], self::UNITS),
            'currency' => CurrencyData::forProperty($property),
        ];
    }

    /**
     * The choices of a fare picker: the available fares of the unit, and the item the field already has when it does
     * not fit, marked "Not a fare", so nothing is cleared silently.
     *
     * @return list<array{value: string, label: string, amount: ?string}>
     */
    public function options(Property $property, ChargingUnit $unit, ?ChargeItem $current = null): array
    {
        $options = $this->query($property)
            ->where('charging_unit', $unit->value)
            ->active()
            ->where('auto_add', false)
            ->whereNotNull('default_amount')
            ->ordered()
            ->get()
            ->map(fn (ChargeItem $item): array => ['value' => (string) $item->id, 'label' => $item->name, 'amount' => $item->default_amount])
            ->all();

        if ($current !== null && ! $this->fits($current, $unit)) {
            $options[] = ['value' => (string) $current->id, 'label' => __(':name (Not a fare)', ['name' => $current->name]), 'amount' => $current->default_amount];
        }

        return array_values($options);
    }

    /**
     * How many available departures and available routes use each fare, keyed by charge item id. A route counts once,
     * even when it uses the fare for both prices.
     *
     * @return array<int, array{departures: int, routes: int}>
     */
    public function availableCounts(Property $property): array
    {
        $counts = [];

        TransportDeparture::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->whereNotNull('charge_item_id')
            ->selectRaw('charge_item_id, count(*) as departures')
            ->groupBy('charge_item_id')
            ->get()
            ->each(function (TransportDeparture $row) use (&$counts): void {
                $counts[(int) $row->charge_item_id] = ['departures' => (int) $row->departures, 'routes' => 0];
            });

        TransportRoute::query()
            ->where('property_id', $property->id)
            ->where('active', true)
            ->get(['per_person_charge_item_id', 'private_charge_item_id'])
            ->each(function (TransportRoute $route) use (&$counts): void {
                foreach (array_unique(array_filter([$route->per_person_charge_item_id, $route->private_charge_item_id])) as $id) {
                    $counts[$id] ??= ['departures' => 0, 'routes' => 0];
                    $counts[$id]['routes']++;
                }
            });

        return $counts;
    }

    /** Whether any departure or route, available or not, uses the charge item. */
    public function isUsed(ChargeItem $chargeItem): bool
    {
        return TransportDeparture::query()->where('charge_item_id', $chargeItem->id)->exists()
            || $this->routesUsing($chargeItem)->exists();
    }

    /** Whether an available departure or route uses the charge item. Pass `$lock` inside a transaction to hold those rows. */
    public function isUsedByAvailable(ChargeItem $chargeItem, bool $lock = false): bool
    {
        $departures = TransportDeparture::query()->where('charge_item_id', $chargeItem->id)->where('active', true);
        $routes = $this->routesUsing($chargeItem)->where('active', true);

        return ($lock ? $departures->lockForUpdate() : $departures)->exists()
            || ($lock ? $routes->lockForUpdate() : $routes)->exists();
    }

    /** @return Builder<TransportRoute> */
    private function routesUsing(ChargeItem $chargeItem): Builder
    {
        return TransportRoute::query()->where(fn (Builder $query) => $query
            ->where('per_person_charge_item_id', $chargeItem->id)
            ->orWhere('private_charge_item_id', $chargeItem->id));
    }
}
