<?php

namespace App\Services\Concierge;

use App\Models\RatePlan;
use Brick\Money\Money;

/**
 * One plan of a room set: the plan every room of the set uses, and the total of all its rooms for the whole stay.
 */
final readonly class ConciergeRoomSetPlan
{
    public function __construct(public RatePlan $ratePlan, public Money $total) {}
}
