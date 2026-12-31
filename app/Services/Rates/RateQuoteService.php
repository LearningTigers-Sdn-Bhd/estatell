<?php

namespace App\Services\Rates;

use App\Enums\AgeBandPricing;
use App\Enums\PricingBasis;
use App\Enums\SellUnit;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Services\NightAudit\FirstBusinessDate;
use App\Services\Rates\Pricing\DayUsePricing;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\Pricing\PackagePricePart;
use App\Services\Rates\Pricing\PackagePriceParts;
use App\Services\Rates\Pricing\PackagePricing;
use App\Services\Rates\Pricing\PricedNights;
use App\Services\Rates\Pricing\QuoteRefused;
use App\Services\Rates\Pricing\StayContext;
use App\Services\Rates\Pricing\StayPricePart;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Prices a stay night by night with the strategy of the plan's pricing basis. A derived plan is priced as its parent.
 * `DynamicRates` changes the nights by occupancy when the property has it on. A derived plan is then adjusted by `DerivedRateResolver`. The strategy then fits the nights to the plan's inclusions. It reads only. Restrictions are
 * checked by `RestrictionCheck`, not here. A night before the property's go-live date is never charged, so when one of
 * them has no rate it needs none: every night before go-live then prices at 0.00 and only the nights from go-live are
 * priced and fitted (a missing rate from go-live on is still refused).
 */
class RateQuoteService
{
    public function __construct(private StayDiscount $stayDiscount, private DerivedRateResolver $derivedRateResolver, private DayUsePricing $dayUsePricing, private FirstBusinessDate $firstBusinessDate, private DynamicRates $dynamicRates, private PackagePriceParts $packagePriceParts) {}

    public function quote(RateQuoteRequest $request): RateQuote
    {
        try {
            $priced = $this->priceNights($request);
        } catch (QuoteRefused $refused) {
            return RateQuote::refused($refused->reason, $refused->date, $refused->detail);
        }

        $request->ratePlan->loadMissing('stayDiscounts');

        $nights = $this->stayDiscount->apply($request->ratePlan->stayDiscounts, $priced->nights, $priced->discountUnits);

        if ($nights === []) {
            return RateQuote::refused(RateQuote::REFUSAL_INVALID_STAY);
        }

        return RateQuote::quoted($nights);
    }

    /**
     * Prices one day use block with `DayUsePricing`. Days and hours only: no nights, no long-stay discount and no
     * derived plan. `$ignoreStopSell` is for a caller that has accepted a restriction override.
     */
    public function quoteDayUse(RoomType $roomType, RatePlan $plan, CarbonInterface $date, int $hours, bool $ignoreStopSell = false, bool $ignoreHoursLimit = false): DayUseQuote
    {
        $currency = $plan->property->settings?->currency->getCurrencyCode()
            ?? throw new InvalidArgumentException('The property needs settings with a currency to quote a day use.');

        try {
            return DayUseQuote::quoted($this->dayUsePricing->price($plan, $roomType, $date, $hours, $currency, $ignoreStopSell, $ignoreHoursLimit));
        } catch (QuoteRefused $refused) {
            return DayUseQuote::refused($refused->reason, $refused->date);
        }
    }

    /**
     * Prices every night of the stay before the long-stay discount, so a caller can try other discount rules.
     *
     * @throws QuoteRefused when the stay cannot be priced
     */
    public function priceNights(RateQuoteRequest $request): PricedNights
    {
        $plan = $request->ratePlan;
        $roomType = $request->roomType;
        $arrival = $request->arrival->toImmutable()->startOfDay();
        $departure = $request->departure->toImmutable()->startOfDay();

        if ($arrival->diffInDays($departure) < 1) {
            throw new QuoteRefused(RateQuote::REFUSAL_INVALID_STAY);
        }

        if ($request->adults < 1 && ! $this->isChildBed($request->roomType, $request->adults, $request->childAges, $request->beds)) {
            throw new QuoteRefused(RateQuote::REFUSAL_ADULTS_REQUIRED);
        }

        if ($request->beds < 1) {
            throw new QuoteRefused(RateQuote::REFUSAL_BEDS_REQUIRED);
        }

        if ($plan->pricing_basis === PricingBasis::DayUse) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_NOT_NIGHTLY);
        }

        if ($plan->archived_at !== null) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_ARCHIVED);
        }

        $pricingPlan = $plan->parent_rate_plan_id === null ? $plan : $plan->loadMissing('parent')->parent;

        if ($pricingPlan->archived_at !== null) {
            throw new QuoteRefused(RateQuote::REFUSAL_PLAN_ARCHIVED);
        }

        if (! $plan->roomTypes()->whereKey($roomType->id)->exists()) {
            throw new QuoteRefused(RateQuote::REFUSAL_ROOM_TYPE_NOT_SOLD);
        }

        $currency = $plan->property->settings?->currency->getCurrencyCode()
            ?? throw new InvalidArgumentException('The property needs settings with a currency to quote a stay.');

        $stay = $this->stayContext($request, $pricingPlan, $currency);
        $strategy = app($pricingPlan->pricing_basis->strategy());
        $unpriced = [];

        try {
            $nights = $strategy->priceStay($stay, $arrival, $departure);
        } catch (QuoteRefused $refused) {
            $goLive = $this->goLiveFor($pricingPlan, $refused);

            if ($goLive === null) {
                throw $refused;
            }

            $zero = Money::zero($currency);

            for ($date = $arrival; $date->lt($departure) && $date->lt($goLive); $date = $date->addDay()) {
                $unpriced[] = NightPrice::of($date, $zero, $zero, $zero);
            }

            $nights = $goLive->lt($departure) ? $strategy->priceStay($stay, $goLive, $departure) : [];
        }

        $nights = $this->dynamicRates->adjust($pricingPlan, $roomType, array_values($nights), $request->reservationId, $request->occupancy);

        if ($nights !== [] && $pricingPlan !== $plan) {
            $units = $strategy->discountUnits($stay);
            $nights = array_map(fn ($night) => $this->derivedRateResolver->resolve($night, $plan, $units), $nights);
        }

        if ($nights !== []) {
            $nights = $strategy->fitInclusions($nights, $plan->loadMissing('inclusions')->inclusions, $stay->adults + count($stay->childAgeGroupIds));
            $nights = $this->withParts($nights, $stay, $plan, $arrival);
        }

        $all = [...$unpriced, ...$nights];

        if ($all === []) {
            throw new QuoteRefused(RateQuote::REFUSAL_INVALID_STAY);
        }

        return new PricedNights($all, $strategy->discountUnits($stay));
    }

    /**
     * A package's nights with its price parts, read from the plan that prices the stay.
     *
     * @param  non-empty-list<NightPrice>  $nights
     * @return non-empty-list<NightPrice>
     *
     * @throws QuoteRefused when the parts and the inclusions take more than the price
     */
    private function withParts(array $nights, StayContext $stay, RatePlan $plan, CarbonImmutable $arrival): array
    {
        if ($stay->ratePlan->pricing_basis !== PricingBasis::Package || $stay->ratePlan->loadMissing('parts')->parts->isEmpty()) {
            return $nights;
        }

        $pricing = app(PackagePricing::class);
        $row = $pricing->priceRow($stay, $arrival);
        $lines = $pricing->parts($stay, $row, $arrival);
        $of = Money::sum(...array_map(fn (PackagePricePart $line): Money => $line->amount, $lines));

        return $this->packagePriceParts->onNights($nights, $this->packagePriceParts->ofStay($stay->ratePlan, $row, $lines, $stay->currency), $of, $plan->inclusions, $stay->adults + count($stay->childAgeGroupIds));
    }

    /**
     * The go-live date when the refusal is a missing rate on a night before it, so those nights need no rate. Null for
     * any other refusal, and for a missing rate from go-live on.
     */
    private function goLiveFor(RatePlan $pricingPlan, QuoteRefused $refused): ?CarbonImmutable
    {
        if ($refused->reason !== RateQuote::REFUSAL_RATE_MISSING || $refused->date === null) {
            return null;
        }

        $goLive = $this->firstBusinessDate->date($pricingPlan->property);

        return $goLive !== null && $refused->date->toImmutable()->startOfDay()->lt($goLive) ? $goLive : null;
    }

    /**
     * The paying guests of the party (the request's `party`, or this stay): every adult (a bed counts as one) and every
     * child whose age group the plan does not price Free. An infant the plan lets stay free does not count toward a tier.
     * Only a package uses it.
     */
    private function payingPax(RateQuoteRequest $request, RatePlan $pricingPlan): int
    {
        if ($pricingPlan->pricing_basis !== PricingBasis::Package) {
            return $request->adults;
        }

        $party = $request->party ?? new QuoteParty($request->adults * max(1, $request->beds), $request->childAges);
        [$adults, $groupIds] = $this->mapAges($request->ratePlan->property_id, $party->adults, $party->childAges);
        $free = $pricingPlan->childPrices->where('pricing', AgeBandPricing::Free)->pluck('property_age_group_id')->all();

        return $adults + count(array_filter($groupIds, fn (int $groupId): bool => ! in_array($groupId, $free, true)));
    }

    /**
     * A bed of its own for one child: a dorm sells one occupant per bed, so a child in a dorm is a bed unit of no adults
     * and one child. See docs/12-reservations/03-bed-bookings.md#children.
     *
     * @param  list<int>  $childAges
     */
    public function isChildBed(RoomType $roomType, int $adults, array $childAges, int $beds = 1): bool
    {
        return $roomType->sell_unit === SellUnit::Bed && $adults === 0 && count($childAges) === 1 && $beds === 1;
    }

    /**
     * Maps each child age to the property's age group. An age past the last group is an adult.
     *
     * @return array{0: int, 1: list<int>}
     */
    private function splitGuests(RateQuoteRequest $request): array
    {
        return $this->mapAges($request->ratePlan->property_id, $request->adults, $request->childAges);
    }

    /**
     * The stay as a pricing strategy reads it: the guests mapped to age groups, the paying guests of the party, and
     * whether a lone adult shares with a child.
     */
    private function stayContext(RateQuoteRequest $request, RatePlan $pricingPlan, string $currency): StayContext
    {
        $pricingPlan->loadMissing('childPrices');
        [$adults, $childAgeGroupIds] = $this->splitGuests($request);

        return new StayContext($pricingPlan, $request->roomType, $adults, $childAgeGroupIds, $request->beds, $currency, $this->payingPax($request, $pricingPlan), $adults === 1 && $this->hasOlderChild($pricingPlan->property_id, $childAgeGroupIds), ($request->party->childAges ?? $request->childAges) !== []);
    }

    /**
     * The parts of a package stay's price (adults, each child, the single supplement, beds), the price row's pax range
     * and the party's paying guests, for the package booking page's breakdown. Priced as `quote()` prices it, so they add
     * up to the quote's total.
     *
     * @return array{parts: list<PackagePricePart>, priceParts: list<StayPricePart>, minPax: int|null, maxPax: int|null, payingPax: int}
     *
     * @throws QuoteRefused when the stay cannot be priced
     */
    public function packageBreakdown(RateQuoteRequest $request): array
    {
        $plan = $request->ratePlan;
        $pricingPlan = $plan->parent_rate_plan_id === null ? $plan : $plan->loadMissing('parent')->parent;
        $currency = $plan->property->settings?->currency->getCurrencyCode()
            ?? throw new InvalidArgumentException('The property needs settings with a currency to quote a stay.');
        $stay = $this->stayContext($request, $pricingPlan, $currency);
        $pricing = app(PackagePricing::class);
        $arrival = $request->arrival->toImmutable()->startOfDay();
        $row = $pricing->priceRow($stay, $arrival);

        $parts = $pricing->parts($stay, $row, $arrival);

        return ['parts' => $parts, 'priceParts' => $this->packagePriceParts->ofStay($pricingPlan, $row, $parts, $currency), 'minPax' => $row->min_pax, 'maxPax' => $row->max_pax, 'payingPax' => $stay->partyPax];
    }

    /**
     * Whether a child is in an age group above the infant band (the property's youngest group, when it has more than
     * one). A lone adult with such a child pays no single supplement; with only an infant they still do. Tanini: a
     * child is 4–12, an infant 0–3. See docs/08-rates/03-pricing-strategies.md#single-supplement.
     *
     * @param  list<int>  $childAgeGroupIds
     */
    private function hasOlderChild(int $propertyId, array $childAgeGroupIds): bool
    {
        if ($childAgeGroupIds === []) {
            return false;
        }

        $groups = PropertyAgeGroup::query()->where('property_id', $propertyId)->orderBy('min_age')->pluck('id')->all();
        $infantBand = count($groups) > 1 ? $groups[0] : null;

        return array_any($childAgeGroupIds, fn (int $groupId): bool => $groupId !== $infantBand);
    }

    /**
     * @param  list<int>  $childAges
     * @return array{0: int, 1: list<int>}
     */
    private function mapAges(int $propertyId, int $adults, array $childAges): array
    {
        $groupIds = [];

        if ($childAges === []) {
            return [$adults, $groupIds];
        }

        $groups = PropertyAgeGroup::query()->where('property_id', $propertyId)->get();

        foreach ($childAges as $age) {
            $group = $groups->first(fn (PropertyAgeGroup $group): bool => $age >= $group->min_age && $age <= $group->max_age);

            if ($group === null) {
                $adults++;
            } else {
                $groupIds[] = $group->id;
            }
        }

        return [$adults, $groupIds];
    }
}
