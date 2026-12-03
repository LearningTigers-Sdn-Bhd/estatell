<?php

namespace App\Data\UnitOwners;

use App\Enums\OwnerNightState;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One day of one unit on the owner calendar.
 */
class OwnerCalendarCellData extends Data
{
    public function __construct(
        public string $date,
        public OwnerNightState $state,
    ) {}

    public static function forDate(CarbonImmutable $date, OwnerNightState $state): self
    {
        return new self($date->toDateString(), $state);
    }
}
