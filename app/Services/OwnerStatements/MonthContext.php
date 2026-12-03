<?php

namespace App\Services\OwnerStatements;

use App\Enums\OwnerRevenueBase;
use App\Models\PropertyCost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What every owner of a property shares in one month: the revenue base, the costs that apply and who carries them. It
 * is read once and passed to each owner's statement, so a page for many owners does not read it again for each owner.
 */
final readonly class MonthContext
{
    /**
     * @param  Collection<int, PropertyCost>  $costs
     * @param  array<int, array<int, true>>  $pools  Room IDs that carry each cost, indexed by cost ID.
     * @param  array<int, int>  $nightsByRoom  Booked nights of every room of the property, indexed by room ID.
     */
    public function __construct(
        public CarbonImmutable $month,
        public OwnerRevenueBase $base,
        public Collection $costs,
        public array $pools,
        public array $nightsByRoom,
    ) {}
}
