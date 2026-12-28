<?php

namespace App\Services\Rates\Pricing;

use App\Models\PackagePrice;
use Carbon\CarbonImmutable;

/**
 * Why a package has no price for a party: its arrival date is priced, but not for this many paying guests. The message
 * is for staff only, because it lists the guest ranges the package is priced for. See
 * docs/09-packages/02-package-prices.md#pax-tiers.
 */
class PackageGuestGap
{
    /**
     * The message naming the party's paying guests and the priced ranges, or null when the date itself has no price.
     */
    public function message(StayContext $stay, CarbonImmutable $arrival): ?string
    {
        $ranges = PackagePrice::query()
            ->forStay($stay->ratePlan, $stay->roomType, $arrival)
            ->orderByRaw('min_pax asc nulls first')
            ->orderByRaw('max_pax asc nulls last')
            ->get(['min_pax', 'max_pax'])
            ->map(fn (PackagePrice $price): string => $this->range($price->min_pax, $price->max_pax))
            ->unique()
            ->values();

        if ($ranges->isEmpty()) {
            return null;
        }

        $guests = $stay->partyHasChildren
            ? trans_choice(':count paying guest|:count paying guests', $stay->partyPax)
            : trans_choice(':count guest|:count guests', $stay->partyPax);
        $priced = match (true) {
            $ranges->count() > 1 => __(':ranges guests', ['ranges' => $ranges->join(', ', ' '.__('and').' ')]),
            $ranges->first() === '1' => __('1 guest only'),
            default => __(':ranges guests only', ['ranges' => $ranges->first()]),
        };

        return __('No price for :guests. This package is priced for :priced.', ['guests' => $guests, 'priced' => $priced]);
    }

    private function range(?int $min, ?int $max): string
    {
        $min ??= 1;

        return match ($max) {
            null => __(':count or more', ['count' => $min]),
            $min => (string) $max,
            default => $min.'–'.$max,
        };
    }
}
