<?php

namespace App\Actions\Rates;

use App\Data\Rates\RateRestrictionsData;
use App\Enums\PricingBasis;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

class SaveRates
{
    public function __construct(private UpsertRates $upsertRates) {}

    /**
     * Save prices and restrictions for a date range, one room type at a time.
     *
     * `$days` of a room type are keyed by ISO weekday (1 = Monday). A weekday with no amount leaves its price alone.
     * A weekday with an amount sets the price and replaces the occupancy prices of every date it covers.
     * On a Day use plan a weekday carries hour prices instead of an amount: it replaces the hour prices inside the
     * plan's current hours range for every date it covers, and keeps hour prices outside the range.
     * `$restrictions` holds only the restriction columns to change. They apply to every date of the range,
     * and dates with no rate row yet get one.
     *
     * Returns the number of dates written, or false for an archived plan, a room type the plan does not sell,
     * an amount on a package plan or a derived plan, hour prices on any other plan, an amount on a Day use plan, or a range or restriction set that would leave a min stay above a max stay.
     *
     * @param  list<array{room_type_id: int, days: array<int, array{amount: string|null, hours?: list<array{hours: int, amount: string}>, occupancy: list<array{adults: int, amount: string}>}>}>  $roomTypes
     * @param  RateRestrictionsData  $restrictions  Only the columns sent on it are changed.
     * @param  PricingBasis|null  $shownBasis  The pricing type the page showed. A price typed for another type is refused. Null skips the check.
     */
    public function __invoke(User $actor, RatePlan $ratePlan, string $from, string $to, array $roomTypes, RateRestrictionsData $restrictions = new RateRestrictionsData, ?PricingBasis $shownBasis = null): int|false
    {
        $columns = $restrictions->columns();

        return DB::transaction(function () use ($actor, $ratePlan, $from, $to, $roomTypes, $columns, $shownBasis): int|false {
            $ratePlan = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);
            $first = Date::parse($from)->startOfDay();
            $last = Date::parse($to)->startOfDay();

            if ($ratePlan->archived_at !== null || $last->lt($first)) {
                return false;
            }

            $roomTypeIds = array_column($roomTypes, 'room_type_id');
            $linkedNames = $ratePlan->roomTypes()->whereNull('room_types.archived_at')->pluck('room_types.name', 'room_types.id')->all();
            $linkedIds = array_keys($linkedNames);

            if ($roomTypeIds === [] || array_diff($roomTypeIds, $linkedIds) !== []) {
                return false;
            }

            $existing = Rate::query()
                ->where('rate_plan_id', $ratePlan->id)
                ->whereIn('room_type_id', $roomTypeIds)
                ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
                ->get()
                ->keyBy(fn (Rate $rate): string => $rate->room_type_id.'|'.$rate->date->toDateString());

            $rows = [];
            $pricesSent = false;
            $changed = [];
            $occupancy = [];
            $hours = [];
            $isDayUse = $ratePlan->pricing_basis === PricingBasis::DayUse;

            foreach ($roomTypes as $roomType) {
                for ($date = $first; $date->lte($last); $date = $date->addDay()) {
                    $day = $roomType['days'][$date->dayOfWeekIso] ?? null;
                    $amount = $day['amount'] ?? null;
                    $dayHours = $day['hours'] ?? [];

                    if ($isDayUse ? $amount !== null : $dayHours !== []) {
                        return false;
                    }

                    if ($amount === null && $dayHours === [] && $columns === []) {
                        continue;
                    }

                    $pricesSent = $pricesSent || $amount !== null || $dayHours !== [];

                    if ($amount !== null && ($ratePlan->pricing_basis === PricingBasis::Package || $ratePlan->parent_rate_plan_id !== null || ($shownBasis !== null && $ratePlan->pricing_basis !== $shownBasis))) {
                        return false;
                    }

                    $key = $roomType['room_type_id'].'|'.$date->toDateString();
                    $current = $existing->get($key);

                    $row = [
                        'room_type_id' => $roomType['room_type_id'],
                        'date' => $date->toDateString(),
                        'amount' => $amount === null ? $current?->amount : number_format((float) $amount, 2, '.', ''),
                        'min_stay' => $current?->min_stay,
                        'max_stay' => $current?->max_stay,
                        'closed_to_arrival' => $current->closed_to_arrival ?? false,
                        'closed_to_departure' => $current->closed_to_departure ?? false,
                        'stop_sell' => $current->stop_sell ?? false,
                    ];
                    foreach ($columns as $column => $value) {
                        if ($row[$column] !== $value) {
                            $changed[$column] = true;
                        }
                    }

                    $row = array_merge($row, $columns);

                    if ($row['min_stay'] !== null && $row['max_stay'] !== null && $row['max_stay'] < $row['min_stay']) {
                        return false;
                    }

                    $rows[] = $row;

                    if ($dayHours !== []) {
                        $hours[$key] = array_map(
                            fn (array $price): array => [
                                'hours' => $price['hours'],
                                'amount' => number_format((float) $price['amount'], 2, '.', ''),
                            ],
                            $dayHours,
                        );
                    }

                    if ($amount !== null) {
                        $occupancy[$key] = array_map(
                            fn (array $price): array => [
                                'adults' => $price['adults'],
                                'amount' => number_format((float) $price['amount'], 2, '.', ''),
                            ],
                            $day['occupancy'],
                        );
                    }
                }
            }

            $written = ($this->upsertRates)($ratePlan->id, $rows, $occupancy, $hours, $ratePlan->day_use_min_hours, $ratePlan->day_use_max_hours);

            if ($written > 0) {
                activity()
                    ->performedOn($ratePlan)
                    ->causedBy($actor)
                    ->event('rates.updated')
                    ->withProperties([
                        'property_id' => $ratePlan->property_id,
                        'from' => $first->toDateString(),
                        'to' => $last->toDateString(),
                        'room_type_ids' => $roomTypeIds,
                        'dates' => $written,
                        'prices' => $pricesSent,
                        'restrictions' => array_intersect_key($columns, $changed),
                    ])
                    ->log($this->description($pricesSent, array_intersect_key($columns, $changed), $first, $last, array_map(fn (int $id): string => $linkedNames[$id], $roomTypeIds)));
            }

            return $written;
        });
    }

    /**
     * What a save changed, for the activity log: "Rates updated: stop sell on · 27–30 Dec 2026 · 6 room types".
     * A restriction is named only when it changed on at least one date.
     *
     * @param  array{min_stay?: int|null, max_stay?: int|null, closed_to_arrival?: bool, closed_to_departure?: bool, stop_sell?: bool}  $columns
     * @param  list<string>  $roomTypeNames
     */
    private function description(bool $pricesSent, array $columns, CarbonImmutable $first, CarbonImmutable $last, array $roomTypeNames): string
    {
        $changes = $pricesSent ? ['prices'] : [];

        foreach ($columns as $column => $value) {
            $label = str_replace('_', ' ', $column);
            $changes[] = match (true) {
                is_bool($value) => $label.($value ? ' on' : ' off'),
                $value === null => $label.' cleared',
                default => $label.' '.$value,
            };
        }

        $dates = match (true) {
            $first->isSameDay($last) => $first->format('j M Y'),
            $first->isSameMonth($last) => $first->format('j').'–'.$last->format('j M Y'),
            $first->isSameYear($last) => $first->format('j M').' – '.$last->format('j M Y'),
            default => $first->format('j M Y').' – '.$last->format('j M Y'),
        };

        $roomTypes = count($roomTypeNames) === 1 ? $roomTypeNames[0] : count($roomTypeNames).' room types';

        return 'Rates updated: '.($changes === [] ? 'no changes' : implode(', ', $changes)).' · '.$dates.' · '.$roomTypes;
    }
}
