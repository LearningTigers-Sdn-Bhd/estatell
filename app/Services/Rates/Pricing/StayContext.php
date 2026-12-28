<?php

namespace App\Services\Rates\Pricing;

use App\Models\RatePlan;
use App\Models\RoomType;

/**
 * What a strategy needs to price the nights of one stay. Child ages are already mapped to age groups. `partyPax` is the
 * paying guests of the whole booking on the plan, which picks a package price row by pax tier. `sharesWithChild` is true
 * when the one adult has a child older than the infant band (the property's youngest age group): no single supplement.
 * `partyHasChildren` is true when any room of the booking on the plan has a child.
 */
class StayContext
{
    /**
     * @param  list<int>  $childAgeGroupIds  One age group id per child
     */
    public function __construct(
        public readonly RatePlan $ratePlan,
        public readonly RoomType $roomType,
        public readonly int $adults,
        public readonly array $childAgeGroupIds,
        public readonly int $beds,
        public readonly string $currency,
        public readonly int $partyPax = 1,
        public readonly bool $sharesWithChild = false,
        public readonly bool $partyHasChildren = false,
    ) {}
}
