<?php

namespace App\Services\Rates\Pricing;

use App\Models\RatePlan;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;

/**
 * The solo supplements of a per-guest package, once for the stay. Shared by the booking price (`PackagePricing`) and
 * the prices sent to channels (`ChannelAriValues`), so both charge a solo traveller the same.
 *
 * See docs/09-packages/02-package-prices.md#solo-travellers-and-room-minimums.
 */
class PackageSupplements
{
    /**
     * A lone adult in a room: the plan's percent of the adult price when it sets one, else its flat single supplement.
     */
    public function single(RatePlan $plan, Money $adultAmount): Money
    {
        return $plan->single_supplement_percent === null
            ? Money::of($plan->single_supplement, $adultAmount->getCurrency())
            : $this->percentOf($adultAmount, $plan->single_supplement_percent);
    }

    /**
     * One guest alone in a dorm bed: the plan's bed percent of the bed price, or nothing.
     */
    public function bed(RatePlan $plan, Money $bedAmount): Money
    {
        return $plan->bed_single_supplement_percent === null
            ? Money::zero($bedAmount->getCurrency())
            : $this->percentOf($bedAmount, $plan->bed_single_supplement_percent);
    }

    /** Rounded half up to the cent. */
    private function percentOf(Money $amount, string $percent): Money
    {
        return $amount->multipliedBy(BigDecimal::of($percent)->dividedBy(100, 8), RoundingMode::HalfUp);
    }
}
