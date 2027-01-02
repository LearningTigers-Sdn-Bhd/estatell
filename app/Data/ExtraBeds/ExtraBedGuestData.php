<?php

namespace App\Data\ExtraBeds;

use Spatie\LaravelData\Data;

/** A guest of a room who can be set as the one on an extra bed. */
class ExtraBedGuestData extends Data
{
    public function __construct(
        /** The `unit_guests` id. */
        public int $id,
        public string $name,
    ) {}
}
