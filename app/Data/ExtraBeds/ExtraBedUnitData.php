<?php

namespace App\Data\ExtraBeds;

use Spatie\LaravelData\Data;

/**
 * A room of the reservation that can take an extra bed, for the Add extra bed Sheet.
 */
class ExtraBedUnitData extends Data
{
    public function __construct(
        public int $id,
        public string $label,
        public string $arrival,
        public string $departure,
        /** Whether the room type itself takes one more adult, so the rate plan may charge for that adult too. */
        public bool $takesAdult,
        public bool $takesChild,
        /** @var list<ExtraBedGuestData> The guests already in the room. */
        public array $guests,
    ) {}
}
