<?php

namespace App\Actions\Rates;

use App\Enums\PackageUnit;
use App\Enums\PricingBasis;
use App\Enums\Weekday;
use App\Events\ChannelStructureChanged;
use App\Events\RatesChanged;
use App\Models\ChargeItem;
use App\Models\PackagePrice;
use App\Models\PackagePriceChildAmount;
use App\Models\PackagePricePartAmount;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RatePlanPart;
use App\Models\User;
use App\Services\Packages\PackageKeptPrices;
use App\Services\Packages\PackagePriceOverlap;
use Illuminate\Support\Facades\DB;

class SavePackagePricing
{
    public function __construct(private PackagePriceOverlap $overlap, private PackageKeptPrices $keptPrices) {}

    /**
     * Replace a package plan's stay prices and arrival weekdays. Price rows with an `id` are updated, rows without one
     * are added, and rows left out are removed. Rows of a room type the Pricing rules tab does not show (the plan stopped
     * selling it, or it is archived) are kept. Each row has an optional pax range, an optional room minimum
     * (`min_guests`) and its own child amounts by age group, which replace the row's stored ones. A plan that can start
     * on all seven weekdays stores none, which means any day.
     *
     * A package that follows another has no prices of its own, so only its arrival weekdays save.
     *
     * `$parts` are the plan's price parts (`rate_plan_parts`): parts with an `id` are updated, new ones added and parts
     * left out removed, with their amounts. Each price's `part_amounts` name a part by its index in `$parts`, so a new
     * part and its amounts save together. Null leaves the parts and their amounts as they are.
     *
     * Returns false for an archived plan, a plan that is not a package, prices on a package that follows another, a price row whose `id` is not the plan's, a room
     * type the plan does not sell, periods that overlap for one room type and the same paying guests, a child amount
     * for an age group of another property, or a part or charge item that is not the plan's or the property's. A save that changes nothing is not logged.
     *
     * @param  list<array{id: int|null, room_type_id: int|null, arrival_from: string, arrival_to: string, min_pax?: int|null, max_pax?: int|null, min_guests?: int|null, amount: string|int|float, child_amounts?: array<int, string>, part_amounts?: list<array{part: int, age_group_id: int|null, amount: string}>}>  $prices  Dates as `Y-m-d`; child amounts by age group id.
     * @param  list<string>  $weekdays
     * @param  list<int>|null  $shownRoomTypeIds  The room types the page showed, so a page opened before a room type was added back does not remove its prices. Null for every room type the plan sells.
     * @param  list<array{id: int|null, name: string, charge_item_id: int, single_supplement_amount: string}>|null  $parts
     */
    public function __invoke(User $actor, RatePlan $ratePlan, array $prices, array $weekdays, ?array $shownRoomTypeIds = null, ?PackageUnit $shownUnit = null, ?array $parts = null, ?bool $splitPolicyFees = null): bool
    {
        return DB::transaction(function () use ($actor, $ratePlan, $prices, $weekdays, $shownRoomTypeIds, $shownUnit, $parts, $splitPolicyFees): bool {
            $ratePlan = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($ratePlan->archived_at !== null || $ratePlan->pricing_basis !== PricingBasis::Package || ($ratePlan->parent_rate_plan_id !== null && $prices !== []) || ($shownUnit !== null && $ratePlan->package_unit !== $shownUnit)) {
                return false;
            }

            $existing = $ratePlan->packagePrices()->with('childAmounts')->get()->keyBy('id');
            $ageGroupIds = PropertyAgeGroup::query()->where('property_id', $ratePlan->property_id)->pluck('id')->all();
            $givenIds = array_filter(array_column($prices, 'id'), fn (?int $id): bool => $id !== null);
            $linked = $ratePlan->roomTypes()->pluck('room_types.id')->all();

            if (
                array_diff($givenIds, $existing->keys()->all()) !== []
                || ($ratePlan->fixed_nights === 0
                    ? array_filter(array_column($prices, 'room_type_id'), fn (?int $id): bool => $id !== null) !== []
                    : array_diff(array_column($prices, 'room_type_id'), $linked) !== [])
                || $this->overlap->firstOverlap($prices) !== null
                || array_diff(collect($prices)->flatMap(fn (array $price): array => array_keys($price['child_amounts'] ?? []))->all(), $ageGroupIds) !== []
                || ! $this->partsAreValid($ratePlan, $parts ?? [], $prices, $ageGroupIds)
            ) {
                return false;
            }

            $changed = false;
            $partIds = $parts === null ? null : $this->saveParts($ratePlan, $parts, $changed);

            if ($splitPolicyFees !== null && $ratePlan->split_policy_fees !== $splitPolicyFees) {
                $ratePlan->forceFill(['split_policy_fees' => $splitPolicyFees])->save();
                $changed = true;
            }

            foreach ($prices as $price) {
                $row = $price['id'] === null ? null : $existing->get($price['id']);
                $attributes = [
                    'room_type_id' => $price['room_type_id'],
                    'arrival_from' => $price['arrival_from'],
                    'arrival_to' => $price['arrival_to'],
                    'min_pax' => $price['min_pax'] ?? null,
                    'max_pax' => $price['max_pax'] ?? null,
                    'min_guests' => $price['min_guests'] ?? null,
                    'amount' => number_format((float) $price['amount'], 2, '.', ''),
                ];

                if ($row === null) {
                    $row = $ratePlan->packagePrices()->create($attributes);
                    $changed = true;
                } elseif (
                    $row->room_type_id !== $attributes['room_type_id']
                    || $row->arrival_from->toDateString() !== $attributes['arrival_from']
                    || $row->arrival_to->toDateString() !== $attributes['arrival_to']
                    || $row->min_pax !== $attributes['min_pax']
                    || $row->max_pax !== $attributes['max_pax']
                    || $row->min_guests !== $attributes['min_guests']
                    || $row->amount !== $attributes['amount']
                ) {
                    $row->update($attributes);
                    $changed = true;
                }

                if ($this->saveChildAmounts($row, $price['child_amounts'] ?? [])) {
                    $changed = true;
                }

                if ($partIds !== null && $this->savePartAmounts($row, $price['part_amounts'] ?? [], $partIds)) {
                    $changed = true;
                }
            }

            $shown = $this->keptPrices->shownRoomTypeIds($ratePlan);
            $shown = $shownRoomTypeIds === null || $ratePlan->fixed_nights === 0 ? $shown : array_intersect($shown, $shownRoomTypeIds);
            $removed = $existing->filter(fn (PackagePrice $row): bool => in_array($row->room_type_id, $shown, true))->keys()->diff($givenIds);

            if ($removed->isNotEmpty()) {
                $ratePlan->packagePrices()->whereIn('id', $removed->all())->delete();
                $changed = true;
            }

            if ($this->saveWeekdays($ratePlan, $weekdays)) {
                $changed = true;
            }

            if ($changed) {
                activity()
                    ->performedOn($ratePlan)
                    ->causedBy($actor)
                    ->event('rate_plan.package_pricing_updated')
                    ->withProperties(['property_id' => $ratePlan->property_id])
                    ->log('Package pricing updated');
            }

            event(RatesChanged::forPlan($ratePlan));

            if ($changed) {
                event(new ChannelStructureChanged($ratePlan->property_id));
            }

            return true;
        });
    }

    /**
     * Every part is the plan's own or new, on a charge item of the property, and every amount names a part and an age
     * group that exist.
     *
     * @param  list<array{id: int|null, name: string, charge_item_id: int, single_supplement_amount: string}>  $parts
     * @param  list<array<string, mixed>>  $prices
     * @param  array<int, int>  $ageGroupIds
     */
    private function partsAreValid(RatePlan $ratePlan, array $parts, array $prices, array $ageGroupIds): bool
    {
        $amounts = collect($prices)->flatMap(fn (array $price): array => $price['part_amounts'] ?? []);
        $ids = array_filter(array_column($parts, 'id'), fn (?int $id): bool => $id !== null);
        $itemIds = array_unique(array_column($parts, 'charge_item_id'));

        return ($parts === [] || ($ratePlan->parent_rate_plan_id === null
            && array_diff($ids, $ratePlan->parts()->pluck('id')->all()) === []
            && ChargeItem::query()->where('property_id', $ratePlan->property_id)->whereIn('id', $itemIds)->count() === count($itemIds)))
            && $amounts->every(fn (array $amount): bool => isset($parts[$amount['part']]) && ($amount['age_group_id'] === null || in_array($amount['age_group_id'], $ageGroupIds, true)));
    }

    /**
     * @param  list<array{id: int|null, name: string, charge_item_id: int, single_supplement_amount: string}>  $parts
     * @return list<int> The part ids, in the order given.
     */
    private function saveParts(RatePlan $ratePlan, array $parts, bool &$changed): array
    {
        $existing = $ratePlan->parts()->get()->keyBy('id');
        $ids = [];

        foreach ($parts as $position => $part) {
            // A page saved twice still has no id for the part it added: the part keeps its row, so bookings stay linked to it.
            $row = $part['id'] === null
                ? $existing->first(fn (RatePlanPart $own): bool => $own->name === $part['name'] && ! in_array($own->id, [...array_column($parts, 'id'), ...$ids], true)) ?? $ratePlan->parts()->make()
                : $existing->get($part['id']);
            $row->fill([
                'name' => $part['name'],
                'charge_item_id' => $part['charge_item_id'],
                'single_supplement_amount' => number_format((float) $part['single_supplement_amount'], 2, '.', ''),
                'position' => $position,
            ]);
            $changed = $changed || $row->isDirty();
            $row->save();
            $ids[] = $row->id;
        }

        $changed = $ratePlan->parts()->whereNotIn('id', $ids)->delete() > 0 || $changed;

        return $ids;
    }

    /**
     * Make the row's part amounts match the given ones. An amount of 0.00 is not stored for the row's own price, and is
     * for a child: it means the child's price has none of the part.
     *
     * @param  list<array{part: int, age_group_id: int|null, amount: string}>  $amounts
     * @param  list<int>  $partIds
     */
    private function savePartAmounts(PackagePrice $row, array $amounts, array $partIds): bool
    {
        $wanted = [];

        foreach ($amounts as $amount) {
            if ($amount['age_group_id'] !== null || (float) $amount['amount'] > 0) {
                $wanted[$partIds[$amount['part']].':'.$amount['age_group_id']] = number_format((float) $amount['amount'], 2, '.', '');
            }
        }

        $current = $row->partAmounts()->get()->mapWithKeys(fn (PackagePricePartAmount $amount): array => [$amount->rate_plan_part_id.':'.$amount->property_age_group_id => $amount->amount])->all();
        ksort($wanted);
        ksort($current);

        if ($wanted === $current) {
            return false;
        }

        $row->partAmounts()->delete();
        $row->partAmounts()->createMany(array_map(function (string $key, string $amount): array {
            [$partId, $groupId] = explode(':', $key);

            return ['rate_plan_part_id' => (int) $partId, 'property_age_group_id' => $groupId === '' ? null : (int) $groupId, 'amount' => $amount];
        }, array_keys($wanted), $wanted));

        return true;
    }

    /**
     * Make the row's child amounts match the given ones, by age group id.
     *
     * @param  array<int, string>  $amounts
     */
    private function saveChildAmounts(PackagePrice $row, array $amounts): bool
    {
        $wanted = array_map(fn (string $amount): string => number_format((float) $amount, 2, '.', ''), $amounts);
        $current = $row->relationLoaded('childAmounts')
            ? $row->childAmounts->mapWithKeys(fn (PackagePriceChildAmount $child): array => [$child->property_age_group_id => $child->amount])->all()
            : [];

        ksort($wanted);
        ksort($current);

        if ($wanted === $current) {
            return false;
        }

        $row->childAmounts()->whereNotIn('property_age_group_id', array_keys($wanted))->delete();

        foreach ($wanted as $groupId => $amount) {
            $row->childAmounts()->updateOrCreate(['property_age_group_id' => $groupId], ['amount' => $amount]);
        }

        return true;
    }

    /**
     * @param  list<string>  $weekdays
     */
    private function saveWeekdays(RatePlan $ratePlan, array $weekdays): bool
    {
        $wanted = array_values(array_unique($weekdays));
        $wanted = count($wanted) === count(Weekday::cases()) ? [] : $wanted;
        $current = $ratePlan->arrivalWeekdays()->get()->map(fn ($row): string => $row->weekday->value)->all();

        if (array_diff($wanted, $current) === [] && array_diff($current, $wanted) === []) {
            return false;
        }

        $ratePlan->arrivalWeekdays()->whereNotIn('weekday', $wanted)->delete();

        foreach (array_diff($wanted, $current) as $weekday) {
            $ratePlan->arrivalWeekdays()->create(['weekday' => $weekday]);
        }

        return true;
    }
}
