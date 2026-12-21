<?php

namespace App\Data\BookingEngine;

use App\Enums\PlaceDistanceKind;
use Spatie\LaravelData\Data;

/**
 * One badge beside a place's km in the staff table, such as "By road" or "9 min walk". The kind picks its icon.
 */
class PlaceDistanceNoteData extends Data
{
    public function __construct(
        public PlaceDistanceKind $kind,
        public string $label,
    ) {}

    /**
     * How the km were measured, then the walk when it is a short one.
     *
     * @return list<self>
     */
    public static function listFor(bool $hasRoad, ?int $walkMinutes): array
    {
        $notes = [$hasRoad ? new self(PlaceDistanceKind::Road, __('By road')) : new self(PlaceDistanceKind::StraightLine, __('Straight line'))];

        if ($walkMinutes !== null) {
            $notes[] = new self(PlaceDistanceKind::Walk, __(':minutes min walk', ['minutes' => $walkMinutes]));
        }

        return $notes;
    }
}
