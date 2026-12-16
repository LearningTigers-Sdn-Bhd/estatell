<?php

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;

/**
 * The preview of Change dates for several units: one line per picked unit, and the total of the units that move,
 * before and after (null while a unit is refused or when none moves). `nights` is null when the units keep arrivals
 * that differ. `error` is a problem with the dates themselves.
 * See docs/18-front-desk/01-check-in-and-check-out.md#change-the-dates-of-a-group.
 */
class GroupDatesPreviewData extends Data
{
    /**
     * @param  list<GroupDatesPreviewLineData>  $lines
     */
    public function __construct(
        public array $lines,
        public ?int $nights,
        public ?string $previousTotal,
        public ?string $newTotal,
        public ?string $difference,
        public bool $restricted,
        public ?string $error,
        /** @var list<StayEffectData> What the change does to facility bookings and dated add-ons (`StayChangePreview`), as rows staff can change. */
        public array $stayEffects = [],
    ) {}

    public static function refused(string $error): self
    {
        return new self([], null, null, null, null, false, $error);
    }
}
