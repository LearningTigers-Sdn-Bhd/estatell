<?php

namespace App\Services\Folio;

use App\Enums\SystemTransactionCode;
use App\Models\BookedPricePart;
use App\Models\ReservationUnit;
use App\Models\TransactionCode;
use App\Models\UnitNight;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Packages\BookedPriceSplit;
use App\Services\Rates\Pricing\PackagePriceParts;
use App\Services\Rates\Pricing\StayPricePart;
use App\Services\Reservations\UnitNationality;
use Brick\Money\Money;

/**
 * A cancellation, no-show, early departure or late check-out fee with its taxes, for the previews and the posting. The
 * whole fee takes the taxes of the policy's code. A package that splits its fees (`rate_plans.split_policy_fees`)
 * divides it as the booked nights are divided, and each part takes the taxes of its own charge item. A late check-out
 * fee is not part of the package price, so it never splits. See docs/09-packages/06-price-parts.md#fees.
 */
class PolicyFeeQuotes
{
    public function __construct(
        private TaxCalculator $taxCalculator,
        private UnitNationality $unitNationality,
        private BookedPriceSplit $bookedPriceSplit,
        private PackagePriceParts $packagePriceParts,
    ) {}

    public function for(ReservationUnit $unit, TransactionCode $code, Money $fee): PolicyFeeQuote
    {
        $property = $unit->property;
        $nationality = $this->unitNationality->for($unit);
        $parts = $code->system_key !== SystemTransactionCode::LateCheckoutRevenue->value && $fee->isPositive() ? $this->parts($unit, $fee) : [];
        $own = $fee;
        $gross = Money::zero($fee->getCurrency());
        $lines = [];

        foreach ($parts as ['part' => $part, 'amount' => $amount]) {
            $tax = $this->taxCalculator->calculate($property, $part->chargeItem->transactionCode, $amount, '1', $nationality);

            if (! $tax->isCalculated()) {
                return PolicyFeeQuote::refused((string) $tax->refusalReason);
            }

            $own = $own->minus($amount);
            $gross = $gross->plus($tax->grossAmount ?? $amount);
            $lines[] = ['part' => $part, 'amount' => $amount, 'tax' => $tax];
        }

        if ($lines !== [] && $own->isZero()) {
            return new PolicyFeeQuote(null, null, $lines, $gross);
        }

        $tax = $this->taxCalculator->calculate($property, $code, $own, '1', $nationality);

        return $tax->isCalculated()
            ? new PolicyFeeQuote($own, $tax, $lines, $gross->plus($tax->grossAmount ?? $own))
            : PolicyFeeQuote::refused((string) $tax->refusalReason);
    }

    /**
     * What each part takes of the fee: its share of the price of the package's nights.
     *
     * @return list<array{part: BookedPricePart, amount: Money}>
     */
    private function parts(ReservationUnit $unit, Money $fee): array
    {
        $plan = $unit->loadMissing(['ratePlan.parent', 'ratePlan.inclusions'])->ratePlan;

        if ($plan === null || ! ($plan->parent ?? $plan)->split_policy_fees) {
            return [];
        }

        $nights = $unit->nights()->where('rate_plan_id', $plan->id)->with('priceParts.chargeItem.transactionCode')->orderBy('date')->get();

        if ($nights->every(fn (UnitNight $night): bool => $night->priceParts->isEmpty())) {
            return [];
        }

        $currency = $fee->getCurrency();
        $prices = array_values($nights->map(fn (UnitNight $night): Money => Money::of($night->amount, $currency))->all());
        $firstNight = $unit->arrival_date->toDateString();
        $gross = array_values($nights->map(fn (UnitNight $night): Money => $this->bookedPriceSplit->gross($night, $currency->getCurrencyCode()))->all());
        $left = $this->packagePriceParts->afterInclusions($gross, $plan->inclusions, $unit->adults + $unit->children, array_values($nights->map(fn (UnitNight $night): bool => $night->date->toDateString() === $firstNight)->all()));
        /** @var array<string, array{part: BookedPricePart, amount: Money}> $sums */
        $sums = [];

        foreach ($nights->values() as $index => $night) {
            foreach ($this->bookedPriceSplit->of($left[$index], $night->priceParts)['parts'] as ['part' => $part, 'amount' => $amount]) {
                $key = $part->name.'|'.$part->charge_item_id;
                $sums[$key] = ['part' => $sums[$key]['part'] ?? $part, 'amount' => isset($sums[$key]) ? $sums[$key]['amount']->plus($amount) : $amount];
            }
        }

        $remainingPrice = Money::zero($currency)->plus(Money::sum(...$prices));
        $remainingFee = $fee;
        $parts = [];

        foreach ($sums as ['part' => $part, 'amount' => $amount]) {
            // Each part is taken from what the parts before it left, so they never take more than the fee.
            $share = Money::min(StayPricePart::share($amount, $remainingFee, $remainingPrice), $remainingFee);
            $remainingFee = $remainingFee->minus($share);
            $remainingPrice = $remainingPrice->minus($amount);

            if ($share->isPositive()) {
                $parts[] = ['part' => $part, 'amount' => $share];
            }
        }

        return $parts;
    }
}
