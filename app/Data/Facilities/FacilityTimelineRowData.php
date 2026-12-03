<?php

namespace App\Data\Facilities;

use App\Enums\FacilityBookedBy;
use App\Enums\FacilityKind;
use App\Models\Facility;
use Spatie\LaravelData\Data;

/**
 * One row in the Activities or Facilities section of the Timeline View; `kind` picks the section. `capacity` is its How many. `single` is true for a
 * facility booked by item with 1 item (a hall): its cells name the booking instead of counting. `unit` names what is
 * counted, for the cell title ("people", "items"), and `bookedBy` picks the bar's icon.
 */
class FacilityTimelineRowData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public FacilityKind $kind,
        public int $capacity,
        public bool $single,
        public string $unit,
        public FacilityBookedBy $bookedBy,
    ) {}

    public static function fromModel(Facility $facility): self
    {
        return new self(
            id: $facility->id,
            name: $facility->name,
            kind: $facility->kind,
            capacity: $facility->capacity,
            single: $facility->booked_by === FacilityBookedBy::Item && $facility->capacity === 1,
            unit: $facility->booked_by->unit($facility->capacity),
            bookedBy: $facility->booked_by,
        );
    }
}
