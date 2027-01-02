<?php

namespace App\Services\Rates\Pricing;

use App\Enums\AgeBandPricing;
use App\Enums\PackagePriceSource;
use App\Models\PackagePrice;
use App\Models\PackagePricePartAmount;
use App\Models\RatePlan;
use App\Models\RatePlanInclusion;
use App\Services\Packages\InclusionAllocator;
use App\Services\Rates\RateQuote;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\AllocationMode;
use Brick\Money\Money;

/**
 * Splits a package's price into its parts (`rate_plan_parts`): what each part takes of the stay, then of each night. The
 * hotel's own part is what the parts and the inclusions leave. See docs/09-packages/06-price-parts.md.
 */
class PackagePriceParts
{
    public function __construct(private InclusionAllocator $inclusionAllocator) {}

    /**
     * What each part takes of the stay price, from the price row's lines (`PackagePricing::parts()`). A part that takes
     * nothing is left out.
     *
     * - The row's own price, a bed supplement and a percent single supplement take the part's adult amount in proportion.
     * - A child takes the part's amount for its age group. With none typed, a child priced as a percent of the adult
     *   takes the same percent of the part, and any other child takes nothing.
     * - The flat single supplement takes the part's `single_supplement_amount`. Extra guests of a room take nothing.
     *
     * @param  list<PackagePricePart>  $lines
     * @return list<StayPricePart>
     */
    public function ofStay(RatePlan $plan, PackagePrice $row, array $lines, string $currency): array
    {
        $plan->loadMissing(['parts', 'childPrices']);

        if ($plan->parts->isEmpty()) {
            return [];
        }

        $row->loadMissing('partAmounts');
        $parts = [];

        foreach ($plan->parts as $part) {
            $typed = $row->partAmounts->where('rate_plan_part_id', $part->id);
            $ownPrice = Money::of($typed->firstWhere('property_age_group_id', null)->amount ?? 0, $currency);
            $total = Money::zero($currency);

            foreach ($lines as $line) {
                $total = $total->plus(match ($line->source) {
                    PackagePriceSource::RowPrice => $ownPrice->multipliedBy($line->quantity),
                    PackagePriceSource::Child => $line->amount->isZero() ? Money::zero($currency) : $this->ofChild($plan, $row, $typed->firstWhere('property_age_group_id', $line->ageGroupId), (int) $line->ageGroupId, $ownPrice),
                    PackagePriceSource::SingleSupplement => $plan->single_supplement_percent === null
                        ? Money::of($part->single_supplement_amount, $currency)
                        : $this->percent($ownPrice, $plan->single_supplement_percent),
                    PackagePriceSource::BedSupplement => $this->percent($ownPrice, (string) $plan->bed_single_supplement_percent),
                    PackagePriceSource::ExtraGuest => Money::zero($currency),
                });
            }

            if ($total->isPositive()) {
                $parts[] = new StayPricePart($part, $total);
            }
        }

        return $parts;
    }

    /**
     * The quoted nights with their parts. The parts were read for `$of` (the price before the plan follows another or
     * dynamic rates change it), so they scale with the price of the nights.
     *
     * @param  non-empty-list<NightPrice>  $nights  In date order, from the stay's first night.
     * @param  list<StayPricePart>  $parts
     * @param  iterable<RatePlanInclusion>  $inclusions
     * @return non-empty-list<NightPrice>
     *
     * @throws QuoteRefused when the parts and the inclusions take more than the price
     */
    public function onNights(array $nights, array $parts, Money $of, iterable $inclusions, int $guests): array
    {
        if ($parts === [] || ! $of->isPositive()) {
            return $nights;
        }

        $totals = array_map(fn (NightPrice $night): Money => $night->total(), $nights);
        $total = Money::sum(...$totals);
        $scaled = $total->isEqualTo($of) ? $parts : array_map(fn (StayPricePart $part): StayPricePart => $part->times($total, $of), $parts);
        $left = Money::sum(...$this->afterInclusions($totals, $inclusions, $guests));

        if (Money::sum(...array_map(fn (StayPricePart $part): Money => $part->amount, $scaled))->isGreaterThan($left)) {
            throw new QuoteRefused(RateQuote::REFUSAL_PACKAGE_BELOW_PARTS);
        }

        $split = $this->split($totals, $scaled, $left, $inclusions, $guests);

        return array_map(fn (NightPrice $night, array $nightParts): NightPrice => $night->withParts($nightParts), $nights, $split);
    }

    /**
     * Each night's parts, in proportion to what its inclusions leave. `$of` is what the inclusions left of the price the
     * parts were taken from, so nights at another total keep the proportion. A night never gets more than it has.
     *
     * @param  non-empty-list<Money>  $nightTotals
     * @param  list<StayPricePart>  $parts
     * @param  iterable<RatePlanInclusion>  $inclusions
     * @param  list<bool>|null  $firstNights  Whether each night is the stay's first; null when the nights start the stay.
     * @return non-empty-list<list<NightPricePart>>
     */
    public function split(array $nightTotals, array $parts, Money $of, iterable $inclusions, int $guests, ?array $firstNights = null): array
    {
        $available = $this->afterInclusions($nightTotals, $inclusions, $guests, $firstNights);
        $total = Money::sum(...$available);
        $split = array_map(fn (): array => [], $available);

        if ($parts === [] || ! $total->isPositive() || ! $of->isPositive()) {
            return $split;
        }

        $left = $available;
        $leftTotal = $total;
        $leftOf = $of;

        foreach ($parts as $part) {
            if (! $leftTotal->isPositive()) {
                break;
            }

            // Each part is taken from what the parts before it left, so rounding never takes more than a night has.
            $amount = $part->times($leftTotal, $leftOf)->amount;
            $shares = $amount->allocate(array_map(fn (Money $money): string => (string) $money->getMinorAmount(), $left), AllocationMode::FloorToLargestRemainder);

            foreach ($shares as $index => $share) {
                if ($share->isPositive()) {
                    $split[$index][] = new NightPricePart($part->part, $share, $available[$index]);
                }

                $left[$index] = $left[$index]->minus($share);
            }

            $leftTotal = $leftTotal->minus($amount);
            $leftOf = $leftOf->minus($part->amount);
        }

        return $split;
    }

    /**
     * The nights of a booked stay with the parts of its whole package. The parts follow the price: a stay at the
     * package's price takes them in full, however many of the package's nights it has, and only its own nights'
     * inclusions come out first. Parts above what is left take all of it.
     *
     * @param  non-empty-list<Money>  $prices  Each night's price.
     * @param  list<StayPricePart>  $parts
     * @param  Money  $of  The package price the parts were read for.
     * @param  iterable<RatePlanInclusion>  $inclusions
     * @param  list<bool>|null  $firstNights
     * @return non-empty-list<list<NightPricePart>>
     */
    public function ofPackage(array $prices, array $parts, Money $of, iterable $inclusions, int $guests, ?array $firstNights = null): array
    {
        $total = Money::sum(...$prices);
        $scaled = $of->isPositive() && ! $total->isEqualTo($of) ? array_map(fn (StayPricePart $part): StayPricePart => $part->times($total, $of), $parts) : $parts;
        $left = Money::max(
            Money::sum(...$this->afterInclusions($prices, $inclusions, $guests, $firstNights)),
            Money::sum(Money::zero($total->getCurrency()), ...array_map(fn (StayPricePart $part): Money => $part->amount, $scaled)),
        );

        return $this->split($prices, $scaled, $left, $inclusions, $guests, $firstNights);
    }

    /**
     * The stay's parts back from its quoted nights, and the whole price they were read for.
     *
     * @param  list<NightPrice>  $nights
     * @return array{of: string, parts: array<int, string>}|null Amounts by part id. Null when no night has parts.
     */
    public function ofNights(array $nights): ?array
    {
        $parts = [];

        foreach ($nights as $night) {
            foreach ($night->parts as $part) {
                $id = (int) $part->part->id;
                $parts[$id] = isset($parts[$id]) ? $parts[$id]->plus($part->amount) : $part->amount;
            }
        }

        return $parts === [] ? null : ['of' => (string) Money::sum(...array_map(fn (NightPrice $night): Money => $night->total(), $nights))->getAmount(), 'parts' => array_map(fn (Money $amount): string => (string) $amount->getAmount(), $parts)];
    }

    /**
     * What the inclusions leave of each night, never below 0.00.
     *
     * @param  list<Money>  $nightTotals
     * @param  iterable<RatePlanInclusion>  $inclusions
     * @param  list<bool>|null  $firstNights
     * @return ($nightTotals is non-empty-list ? non-empty-list<Money> : list<Money>)
     */
    public function afterInclusions(array $nightTotals, iterable $inclusions, int $guests, ?array $firstNights = null): array
    {
        $inclusions = collect($inclusions);

        return array_map(function (Money $total, int $index) use ($inclusions, $guests, $firstNights): Money {
            $left = $total->minus($this->inclusionAllocator->total($total->getCurrency(), $inclusions, $guests, $firstNights[$index] ?? $index === 0));

            return $left->isNegative() ? Money::zero($total->getCurrency()) : $left;
        }, $nightTotals, array_keys($nightTotals));
    }

    private function ofChild(RatePlan $plan, PackagePrice $row, ?PackagePricePartAmount $typed, int $groupId, Money $ownPrice): Money
    {
        if ($typed !== null) {
            return Money::of($typed->amount, $ownPrice->getCurrency());
        }

        $childPrice = $plan->childPrices->firstWhere('property_age_group_id', $groupId);

        return $row->childAmounts->contains('property_age_group_id', $groupId) || $childPrice?->pricing !== AgeBandPricing::Percent
            ? Money::zero($ownPrice->getCurrency())
            : $this->percent($ownPrice, (string) $childPrice->value);
    }

    private function percent(Money $amount, string $percent): Money
    {
        return $amount->multipliedBy(BigDecimal::of($percent)->dividedBy(100, 8), RoundingMode::HalfUp);
    }
}
