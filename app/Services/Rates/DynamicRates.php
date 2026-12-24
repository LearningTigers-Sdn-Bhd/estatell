<?php

namespace App\Services\Rates;

use App\Enums\PricingBasis;
use App\Enums\UnitStatus;
use App\Features\DynamicRates as DynamicRatesFeature;
use App\Features\MarketCalendar as MarketCalendarFeature;
use App\Models\DynamicRateSetting;
use App\Models\MarketCalendar;
use App\Models\MarketDate;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\NightAvailability;
use App\Services\Rates\Pricing\NightPrice;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Pennant\Feature;

/**
 * Changes nightly prices by the occupancy of the room type on each night, and by the holidays and events on it. The
 * highest tier the occupancy reaches counts, and only that one. The percent of a holiday is added to it. It reads only, so saved rates never change. A plan that follows another takes its
 * parent's changed price, so only plans with their own nightly prices are asked about here.
 * See docs/08-rates/06-dynamic-rates.md.
 */
class DynamicRates
{
    /** The limits of a tier, of a holiday and of the two together. */
    public const int MIN_PERCENT = -90;

    public const int MAX_PERCENT = 300;

    public function __construct(private AvailabilityService $availability, private DerivedRateResolver $resolver) {}

    /**
     * The property's settings while its switch and the DynamicRates feature are both on, else null.
     */
    public function active(Property $property): ?DynamicRateSetting
    {
        $settings = $property->loadMissing('dynamicRateSetting')->dynamicRateSetting;

        if (! $settings?->enabled || ! Feature::for($property)->active(DynamicRatesFeature::class)) {
            return null;
        }

        $settings->loadMissing(['tiers', 'holidays', 'ratePlans:id', 'roomTypes:id']);

        // Kept with the settings, because one page can price hundreds of plans and nights.
        if (! $settings->relationLoaded('holidayPercents')) {
            $settings->setRelation('holidayPercents', collect($this->holidayPercents($settings, $property)));
        }

        return $settings;
    }

    /**
     * The calendars that can be picked, each with its dates that are not over on `$today`. A calendar the property
     * hides on its rate calendar can be picked too. None while the property's MarketCalendar feature is off.
     *
     * @return Collection<int, MarketCalendar>
     */
    public function selectableCalendars(Property $property, CarbonInterface $today): Collection
    {
        if (! Feature::for($property)->active(MarketCalendarFeature::class)) {
            return new Collection;
        }

        return MarketCalendar::query()
            ->countingFor($property)
            ->with(['dates' => fn (HasMany $query) => $query
                ->whereIn('id', MarketDate::query()->select('id')->forProperty($property))
                ->whereDate('ends_on', '>=', $today->toDateString())
                ->orderBy('starts_on')
                ->orderBy('id')])
            ->orderBy('id')
            ->get();
    }

    /**
     * The plans that can be picked: active plans with their own nightly prices. A follower moves with its parent.
     *
     * @return Builder<RatePlan>
     */
    public function selectablePlans(Property $property): Builder
    {
        return RatePlan::query()
            ->where('property_id', $property->id)
            ->active()
            ->nightly()
            ->where('pricing_basis', '<>', PricingBasis::Package)
            ->whereNull('parent_rate_plan_id')
            ->where('is_complimentary', false);
    }

    /**
     * The nights with the change of their occupancy's tier and their holidays. `$plan` is the plan whose own prices are used.
     *
     * @param  list<NightPrice>  $nights  In date order
     * @param  array<string, int>|null  $occupancy  Percent by date of this room type, when one caller prices many plans
     * @return list<NightPrice>
     */
    public function adjust(RatePlan $plan, RoomType $roomType, array $nights, ?int $reservationId = null, ?array $occupancy = null): array
    {
        $settings = $nights === [] ? null : $this->active($plan->property);

        if ($settings === null || ! $this->covers($settings, $plan, $roomType->id)) {
            return $nights;
        }

        $occupancy ??= $this->occupancy([$roomType], $nights[0]->date, $nights[array_key_last($nights)]->date, $reservationId)[$roomType->id];

        return array_map(function (NightPrice $night) use ($settings, $occupancy): NightPrice {
            $percent = $this->percent($settings, $occupancy[$night->date->toDateString()] ?? 0, $night->date);

            return $percent === null ? $night : $this->resolver->percent($night, $percent);
        }, $nights);
    }

    /**
     * The percent of the highest tier the occupancy reaches plus the percent of the holiday on the night, inside the
     * limits. Null when it changes nothing. `$settings` comes from `active()`.
     */
    public function percent(DynamicRateSetting $settings, int $occupancy, CarbonInterface $night): ?BigDecimal
    {
        $tier = $settings->tiers->where('occupancy_from', '<=', $occupancy)->sortByDesc('occupancy_from')->first();
        $percent = BigDecimal::of($tier->percent ?? 0)
            ->plus($settings->getRelation('holidayPercents')->get($night->toDateString(), 0))
            ->clamp(self::MIN_PERCENT, self::MAX_PERCENT);

        return $percent->isZero() ? null : $percent;
    }

    /** Whether the plan's own prices of the room type change. */
    public function covers(DynamicRateSetting $settings, RatePlan $plan, int $roomTypeId): bool
    {
        return $plan->pricing_basis !== PricingBasis::Package
            && $settings->ratePlans->contains('id', $plan->id)
            && $settings->roomTypes->contains('id', $roomTypeId);
    }

    /**
     * The occupancy of each room type on its own. The rooms of `$reservationId` are left out, so a booking never raises
     * its own price.
     *
     * @param  iterable<RoomType>  $roomTypes  Room types of one property
     * @return array<int, array<string, int>> Percent by room type id, then by date, `$from` to `$to`, both included
     */
    public function occupancy(iterable $roomTypes, CarbonInterface $from, CarbonInterface $to, ?int $reservationId = null): array
    {
        $nights = $this->availability->nightsForRoomTypes($roomTypes, $from, $to->toImmutable()->addDay());
        $own = $reservationId === null ? [] : $this->ownUnits($from, $to, $reservationId);
        $percents = [];

        foreach ($nights as $roomTypeId => $typeNights) {
            $percents[$roomTypeId] = self::percents($typeNights, $own[$roomTypeId] ?? []);
        }

        return $percents;
    }

    /**
     * Sold units over sellable units of one room type, as a whole percent. An online hold that is not booked yet does
     * not count, so an unpaid visit to the website cannot move prices.
     *
     * @param  list<NightAvailability>  $nights
     * @param  array<string, int>  $leftOut  Sold units that do not count, by date
     * @return array<string, int> Percent by date
     */
    public static function percents(array $nights, array $leftOut = []): array
    {
        $percents = [];

        foreach ($nights as $night) {
            $date = $night->date->toDateString();
            $units = max(0, $night->total - $night->blocked);
            $percents[$date] = $units === 0 ? 0 : (int) round(100 * ($night->booked - ($leftOut[$date] ?? 0)) / $units);
        }

        return $percents;
    }

    /**
     * The percent of each day with a holiday or event that has one. The percent of a date itself wins over the one of
     * its calendar. When more than one date is on a day, the highest percent counts.
     *
     * @return array<string, string> Percent by date
     */
    private function holidayPercents(DynamicRateSetting $settings, Property $property): array
    {
        if ($settings->holidays->isEmpty() || ! Feature::for($property)->active(MarketCalendarFeature::class)) {
            return [];
        }

        $byDate = $settings->holidays->whereNotNull('market_date_id')->pluck('percent', 'market_date_id');
        $byCalendar = $settings->holidays->whereNotNull('market_calendar_id')->pluck('percent', 'market_calendar_id');
        $dates = MarketDate::query()
            ->forProperty($property)
            ->where(fn (Builder $query): Builder => $query->whereIn('id', $byDate->keys())->orWhereIn('market_calendar_id', $byCalendar->keys()))
            ->get(['id', 'market_calendar_id', 'starts_on', 'ends_on']);
        $percents = [];

        foreach ($dates as $date) {
            $percent = $byDate[$date->id] ?? $byCalendar[$date->market_calendar_id];

            for ($day = $date->starts_on; $day->lessThanOrEqualTo($date->ends_on); $day = $day->addDay()) {
                $key = $day->toDateString();
                $percents[$key] = isset($percents[$key]) ? (string) BigDecimal::max($percents[$key], $percent) : $percent;
            }
        }

        return $percents;
    }

    /**
     * @return array<int, array<string, int>> Units the reservation holds, by room type id, then by date
     */
    private function ownUnits(CarbonInterface $from, CarbonInterface $to, int $reservationId): array
    {
        $rows = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.reservation_id', $reservationId)
            ->whereIn('reservation_units.status', array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->whereBetween('unit_nights.date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('reservation_units.room_type_id', 'unit_nights.date')
            ->selectRaw('reservation_units.room_type_id, unit_nights.date as night, count(*) as units')
            ->toBase()
            ->get();
        $units = [];

        foreach ($rows as $row) {
            $units[(int) $row->room_type_id][(string) $row->night] = (int) $row->units;
        }

        return $units;
    }
}
