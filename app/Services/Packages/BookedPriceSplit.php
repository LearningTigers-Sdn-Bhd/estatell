<?php

namespace App\Services\Packages;

use App\Models\BookedPricePart;
use App\Models\UnitNight;
use App\Services\Rates\Pricing\StayPricePart;
use Brick\Money\Money;

/**
 * Splits an amount into a booking's price parts in the proportions it was booked with, and the hotel's own part. An
 * amount equal to the booked one gives the booked cents. See docs/09-packages/06-price-parts.md.
 */
class BookedPriceSplit
{
    /**
     * The price of a night the parts are taken from: before a stay or booking discount, which only the own part takes.
     */
    public function gross(UnitNight $night, string $currency): Money
    {
        return $night->override_amount !== null
            ? Money::of($night->override_amount, $currency)
            : Money::of($night->base_amount, $currency)->plus($night->extra_amount)->plus($night->supplement_amount);
    }

    /**
     * @param  iterable<BookedPricePart>  $parts
     * @return array{own: Money, parts: list<array{part: BookedPricePart, amount: Money}>} Parts of 0.00 are left out.
     */
    public function of(Money $amount, iterable $parts): array
    {
        $own = $amount;
        $left = null;
        $lines = [];

        foreach ($parts as $part) {
            // Each part is taken from what the parts before it left, so the parts never take more than the amount.
            $left ??= Money::of($part->of_amount, $amount->getCurrency());
            $booked = Money::of($part->amount, $amount->getCurrency());
            $share = Money::min(StayPricePart::share($booked, $own, $left), $own);
            $own = $own->minus($share);
            $left = $left->minus($booked);

            if ($share->isPositive()) {
                $lines[] = ['part' => $part, 'amount' => $share];
            }
        }

        return ['own' => $own, 'parts' => $lines];
    }
}
