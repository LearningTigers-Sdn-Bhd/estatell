<?php

namespace App\Services\Rates\Pricing;

use App\Enums\AgeBandPricing;
use App\Enums\PackageUnit;
use App\Enums\SellUnit;
use App\Models\PackagePrice;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RatePlanInclusion;
use App\Services\Packages\InclusionAllocator;
use App\Services\Rates\RateQuote;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * The stay price of a package for the arrival date, split across the nights so the cents always add up.
 *
 * - The price row is the one whose arrival period holds the arrival and whose pax range holds the party's paying guests.
 * - Charged per guest: the price for each adult, plus each child by age group: the row's child amount for the group if
 *   set, else the plan's child price. A Percent child price is a percent of the adult price, a Fixed one is an amount
 *   for the stay. One adult in the room adds the plan's single supplement, once for the stay: the percent of the adult
 *   price when the plan sets one, else the flat amount. With "a child with one adult pays as an adult", the lone
 *   adult's first paying child pays the adult price instead (and there is no supplement). A row with a room minimum
 *   refuses a room with fewer paying guests.
 * - Charged per room: the room price, plus the plan's extra adult and extra child amounts for the stay.
 * - A Bed room type: the price for each bed. A bed of its own for a child (no adults, one child) is the child price. One
 *   guest alone (one bed, the booking's only paying guest) adds the plan's bed supplement percent of the bed price.
 *
 * The adults or room part goes to `base` and the children or extra guests part goes to `extra`, each split on its own.
 * `fitInclusions()` then moves price onto the nights that post more inclusions.
 */
class PackagePricing implements StayPricing
{
    public function __construct(private InclusionAllocator $inclusionAllocator) {}

    public function priceStay(StayContext $stay, CarbonImmutable $arrival, CarbonImmutable $departure): array
    {
        $plan = $stay->ratePlan;
        $nights = (int) $arrival->diffInDays($departure);

        if ($nights !== $plan->fixed_nights) {
            throw new QuoteRefused(RateQuote::REFUSAL_STAY_LENGTH_MISMATCH);
        }

        $price = $this->priceRow($stay, $arrival);
        [$base, $extra] = $this->stayAmounts($stay, $price, $arrival);

        $ratios = array_fill(0, $nights, 1);
        $bases = $base->allocate($ratios, AllocationMode::FloorToFirst);
        $extras = $extra->allocate($ratios, AllocationMode::FloorToFirst);
        $zero = Money::zero($base->getCurrency());

        $prices = array_map(
            fn (int $index): NightPrice => NightPrice::of($arrival->addDays($index), $bases[$index], $extras[$index], $zero),
            array_keys($bases),
        );

        if ($prices === []) {
            throw new QuoteRefused(RateQuote::REFUSAL_INVALID_STAY);
        }

        return $prices;
    }

    /**
     * Splits the stay again so each night covers the inclusions it posts: its inclusions plus an even share of the room
     * part. The stay total does not change. A plan with no inclusions keeps the even split.
     */
    public function fitInclusions(array $nights, iterable $inclusions, int $guests): array
    {
        $currency = $nights[0]->base->getCurrency();
        $inclusions = collect($inclusions);
        $base = Money::sum(...array_map(fn (NightPrice $night): Money => $night->base, $nights));
        $extra = Money::sum(...array_map(fn (NightPrice $night): Money => $night->extra, $nights));
        $nightTotals = $this->spreadByInclusions($base->plus($extra), array_map(fn (int $index): bool => $index === 0, array_keys($nights)), $inclusions, $guests);

        if ($this->inclusionAllocator->total($currency, $inclusions, $guests, true)->isZero()) {
            return $nights;
        }

        // Largest remainder never rounds a night's extra above its total, so the base is never negative.
        $extras = $extra->isZero()
            ? array_fill(0, count($nights), $extra)
            : $extra->allocate(array_map(fn (Money $total): string => (string) $total->getMinorAmount(), $nightTotals), AllocationMode::FloorToLargestRemainder);

        return array_map(
            fn (NightPrice $night, Money $total, Money $nightExtra): NightPrice => NightPrice::of($night->date, $total->minus($nightExtra), $nightExtra, $night->supplement),
            $nights,
            $nightTotals,
            $extras,
        );
    }

    /**
     * @param  list<bool>  $firstNight  Whether each night is the stay's real first night
     * @param  iterable<RatePlanInclusion>  $inclusions
     * @return list<Money>
     */
    public function spreadByInclusions(Money $total, array $firstNight, iterable $inclusions, int $guests): array
    {
        if ($firstNight === []) {
            return [];
        }

        $inclusions = collect($inclusions);
        $nightInclusions = array_map(
            fn (bool $first): Money => $this->inclusionAllocator->total($total->getCurrency(), $inclusions, $guests, $first),
            $firstNight,
        );
        $room = $total->minus(Money::sum(...$nightInclusions));

        if ($room->isNegative()) {
            throw new QuoteRefused(RateQuote::REFUSAL_PACKAGE_BELOW_INCLUSIONS);
        }

        $roomShares = $room->allocate(array_fill(0, count($firstNight), 1), AllocationMode::FloorToFirst);

        return array_map(fn (Money $included, Money $share): Money => $included->plus($share), $nightInclusions, $roomShares);
    }

    /**
     * A discount never applies to a package, so the units do not matter.
     */
    public function discountUnits(StayContext $stay): int
    {
        return 1;
    }

    /**
     * The price row for the stay: its arrival period holds the arrival and its pax range the party's paying guests. A day
     * package (a tour, priced with an unsaved room type) reads the rows with no room type.
     *
     * @throws QuoteRefused when no row fits
     */
    public function priceRow(StayContext $stay, CarbonImmutable $arrival): PackagePrice
    {
        return PackagePrice::query()
            ->with('childAmounts')
            ->where('rate_plan_id', $stay->ratePlan->id)
            ->when($stay->roomType->exists, fn ($rows) => $rows->where('room_type_id', $stay->roomType->id), fn ($rows) => $rows->whereNull('room_type_id'))
            ->where('arrival_from', '<=', $arrival->toDateString())
            ->where('arrival_to', '>=', $arrival->toDateString())
            ->where(fn ($query) => $query->whereNull('min_pax')->orWhere('min_pax', '<=', $stay->partyPax))
            ->where(fn ($query) => $query->whereNull('max_pax')->orWhere('max_pax', '>=', $stay->partyPax))
            ->first() ?? throw new QuoteRefused(RateQuote::REFUSAL_PACKAGE_PRICE_MISSING, $arrival);
    }

    /**
     * The parts of the stay price, the same the quote adds up: what the page's breakdown shows.
     *
     * @return list<PackagePricePart>
     *
     * @throws QuoteRefused when a child's age group has no price
     */
    public function parts(StayContext $stay, PackagePrice $price, CarbonImmutable $arrival): array
    {
        $plan = $stay->ratePlan;
        $amount = Money::of($price->amount, $stay->currency);
        $part = fn (string $label, int $quantity, Money $unit, bool $extra = false): PackagePricePart => new PackagePricePart($label, $quantity, $unit, $unit->multipliedBy($quantity), $extra);
        $groups = $stay->childAgeGroupIds === [] ? collect() : PropertyAgeGroup::query()->whereIn('id', $stay->childAgeGroupIds)->pluck('label', 'id');

        if ($stay->roomType->sell_unit === SellUnit::Bed) {
            if ($stay->adults === 0 && count($stay->childAgeGroupIds) === 1) {
                return [$part(__(':group bed', ['group' => $groups[$stay->childAgeGroupIds[0]] ?? __('Child')]), 1, $this->childPrice($stay, $price, $stay->childAgeGroupIds[0], $amount, $arrival), true)];
            }

            $parts = [$part(trans_choice('Bed|Beds', $stay->beds), $stay->beds, $amount), ...array_map(fn (int $groupId): PackagePricePart => $part(__(':group (shares a bed)', ['group' => $groups[$groupId] ?? __('Child')]), 1, Money::zero($stay->currency), true), $stay->childAgeGroupIds)];
            $bedSupplement = $this->bedSingleSupplement($plan, $amount);

            if ($stay->adults === 1 && $stay->beds === 1 && $stay->childAgeGroupIds === [] && $stay->partyPax === 1 && $bedSupplement->isPositive()) {
                $parts[] = $part(__('Single supplement'), 1, $bedSupplement);
            }

            return $parts;
        }

        if ($plan->package_unit === PackageUnit::PerRoom) {
            $extraAdults = max(0, $stay->adults - $stay->roomType->base_occupancy);

            return array_values(array_filter([
                $part(__('Room'), 1, $amount),
                $extraAdults > 0 ? $part(__('Extra adult'), $extraAdults, Money::of($plan->extra_adult_amount, $stay->currency), true) : null,
                $stay->childAgeGroupIds !== [] ? $part(__('Extra child'), count($stay->childAgeGroupIds), Money::of($plan->extra_child_amount, $stay->currency), true) : null,
            ]));
        }

        $parts = [$part(trans_choice('Adult|Adults', $stay->adults), $stay->adults, $amount)];
        $asAdult = $stay->adults === 1 && $plan->child_with_one_adult_pays_adult;
        $paying = $stay->adults;

        foreach ($stay->childAgeGroupIds as $groupId) {
            $childAmount = $this->childPrice($stay, $price, $groupId, $amount, $arrival);

            if ($childAmount->isZero()) {
                $parts[] = $part($groups[$groupId] ?? __('Child'), 1, $childAmount, true);

                continue;
            }

            $paying++;

            if ($asAdult) {
                $parts[] = $part(__(':group (adult price)', ['group' => $groups[$groupId] ?? __('Child')]), 1, $amount, true);
                $asAdult = false;

                continue;
            }

            $parts[] = $part($groups[$groupId] ?? __('Child'), 1, $childAmount, true);
        }

        if ($price->min_guests !== null && $paying < $price->min_guests) {
            throw new QuoteRefused(RateQuote::REFUSAL_PACKAGE_MIN_GUESTS, $arrival);
        }

        $supplement = $this->singleSupplement($plan, $amount);

        if ($stay->adults === 1 && ! $stay->sharesWithChild && $supplement->isPositive()) {
            $parts[] = $part(__('Single supplement'), 1, $supplement);
        }

        return $parts;
    }

    /**
     * A lone adult's supplement on a per-guest package: the plan's percent of the adult price when it sets one, else its
     * flat single supplement. Rounded half up to the cent.
     */
    public function singleSupplement(RatePlan $plan, Money $adultAmount): Money
    {
        if ($plan->single_supplement_percent !== null) {
            return $adultAmount->multipliedBy(BigDecimal::of($plan->single_supplement_percent)->dividedBy(100, 8), RoundingMode::HalfUp);
        }

        return Money::of($plan->single_supplement, $adultAmount->getCurrency());
    }

    /**
     * The supplement of one guest alone in a dorm bed: the plan's bed percent of the bed price, or nothing.
     */
    public function bedSingleSupplement(RatePlan $plan, Money $bedAmount): Money
    {
        return $plan->bed_single_supplement_percent === null
            ? Money::zero($bedAmount->getCurrency())
            : $bedAmount->multipliedBy(BigDecimal::of($plan->bed_single_supplement_percent)->dividedBy(100, 8), RoundingMode::HalfUp);
    }

    /**
     * @return array{0: Money, 1: Money} The base and the extra for the whole stay
     */
    private function stayAmounts(StayContext $stay, PackagePrice $price, CarbonImmutable $arrival): array
    {
        $zero = Money::zero($stay->currency);
        $base = $zero;
        $extra = $zero;

        foreach ($this->parts($stay, $price, $arrival) as $part) {
            $part->extra ? $extra = $extra->plus($part->amount) : $base = $base->plus($part->amount);
        }

        return [$base, $extra];
    }

    /**
     * A child's stay price: the row's child amount for the age group if set, else the plan's child price (Free,
     * Percent of the adult or bed price, or a Fixed amount for the stay).
     *
     * @throws QuoteRefused when neither prices the age group
     */
    private function childPrice(StayContext $stay, PackagePrice $price, int $groupId, Money $adultAmount, CarbonImmutable $arrival): Money
    {
        $rowAmount = $price->childAmounts->firstWhere('property_age_group_id', $groupId);

        if ($rowAmount !== null) {
            return Money::of($rowAmount->amount, $stay->currency);
        }

        $childPrice = $stay->ratePlan->childPrices->firstWhere('property_age_group_id', $groupId);

        if ($childPrice === null || ($childPrice->pricing !== AgeBandPricing::Free && $childPrice->value === null)) {
            throw new QuoteRefused(RateQuote::REFUSAL_CHILD_PRICE_MISSING, $arrival);
        }

        return match ($childPrice->pricing) {
            AgeBandPricing::Free => Money::zero($stay->currency),
            AgeBandPricing::Percent => $adultAmount->multipliedBy(BigDecimal::of($childPrice->value)->dividedBy(100, 8), RoundingMode::HalfUp),
            AgeBandPricing::Fixed => Money::of($childPrice->value, $stay->currency),
        };
    }
}
