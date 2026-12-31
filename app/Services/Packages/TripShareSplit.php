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
