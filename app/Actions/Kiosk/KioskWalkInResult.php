<?php

namespace App\Actions\Kiosk;

use App\Models\KioskWalkInHold;
use Brick\Money\Money;

/**
 * A walk-in booked and held, or refused. `hold` is the first room's hold, whose stay page takes the payment; `holds` has one per
 * room. `deposit` is what every room still owes.
 */
final readonly class KioskWalkInResult
{
    /** @param list<KioskWalkInHold> $holds */
    public function __construct(public ?KioskWalkInHold $hold = null, public ?Money $deposit = null, public ?string $refusal = null, public array $holds = []) {}
}
