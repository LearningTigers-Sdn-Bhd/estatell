<?php

namespace App\Services\Packages;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Splits one amount over the stays of a trip by what each one owes. It knows only amounts, never a tax, a package or a
 * lodge. It reads and writes nothing. See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class TripShareSplit
{
    /**
     * An amount of everything owed or more pays each part in full, and the rest goes to the main part. A smaller amount is
     * shared in proportion, in cents rounded down, and the cents left go to the main part, or to the largest one when the
     * main part owes nothing.
     *
     * @param  non-empty-list<BigDecimal>  $owed  What each part owes, none below 0
     * @param  int  $main  The index of the main part
     * @return list<BigDecimal> The share of each part, in the same order
     */
    public function shares(BigDecimal $amount, array $owed, int $main): array
    {
        $total = BigDecimal::sum(BigDecimal::zero(), ...$owed);

        if ($amount->isGreaterThanOrEqualTo($total)) {
            $shares = $owed;
            $shares[$main] = $shares[$main]->plus($amount->minus($total));

            return array_values(array_map(fn (BigDecimal $share): BigDecimal => $share->toScale(2), $shares));
        }

        $shares = array_map(fn (BigDecimal $part): BigDecimal => $amount->multipliedBy($part)->dividedBy($total, 2, RoundingMode::Down), $owed);
        $takesCents = $owed[$main]->isPositive() ? $main : $this->largest($owed);
        $shares[$takesCents] = $shares[$takesCents]->plus($amount->minus(BigDecimal::sum(BigDecimal::zero(), ...$shares)));

        return array_values($shares);
    }

    /**
     * The same split, where no part can take more than its own amount: a refund by what is left of each part. Rounding cents
     * that do not fit in the main part go to the first parts with room.
     *
     * @param  BigDecimal  $amount  At most the sum of the parts
     * @param  non-empty-list<BigDecimal>  $left  What each part can give, none below 0
     * @param  int  $main  The index of the main part
     * @return list<BigDecimal> The share of each part, in the same order
     */
    public function capped(BigDecimal $amount, array $left, int $main): array
    {
        $shares = $this->shares($amount, $left, $main);
        $over = BigDecimal::zero();

        foreach ($shares as $index => $share) {
            if ($share->isGreaterThan($left[$index])) {
                $over = $over->plus($share->minus($left[$index]));
                $shares[$index] = $left[$index];
            }
        }

        foreach ($shares as $index => $share) {
            $taken = BigDecimal::min($over, $left[$index]->minus($share));
            $shares[$index] = $share->plus($taken)->toScale(2);
            $over = $over->minus($taken);
        }

        return $shares;
    }

    /**
     * The index of the largest amount, the first one when several are equal.
     *
     * @template TKey of int
     *
     * @param  non-empty-array<TKey, BigDecimal>  $amounts
     * @return TKey
     */
    public function largest(array $amounts): int
    {
        $largest = array_key_first($amounts);

        foreach ($amounts as $index => $amount) {
            if ($amount->isGreaterThan($amounts[$largest])) {
                $largest = $index;
            }
        }

        return $largest;
    }
}
