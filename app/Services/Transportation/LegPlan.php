<?php

namespace App\Services\Transportation;

/**
 * What `SetTransportLeg` writes for one leg, as a strategy worked it out: the leg's columns, the unit's expected time
 * (null leaves it), whether the tick and run start again (another boat or departure), whether a van run is kept with
 * the leg's new time, and the activity log properties and words.
 */
final readonly class LegPlan
{
    /**
     * @param  array<string, mixed>  $attributes  The leg's columns, besides the unit, mode and direction.
     * @param  array<string, mixed>  $log  The activity properties of this mode.
     */
    public function __construct(
        public array $attributes,
        public ?string $unitTime,
        public bool $resetsRun,
        public bool $keepsVanRun,
        public array $log,
        public string $summary,
    ) {}
}
