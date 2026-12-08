<?php

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;

/**
 * One unit in the group dates preview. `unchanged` is a unit already on the dates, which the save skips. `needsRoom`
 * is a unit that can move but cannot keep its room or bed on every new night. `error` is why it cannot move.
 */
class GroupDatesPreviewLineData extends Data
{
    public function __construct(
        public int $unitId,
        public string $label,
        public bool $unchanged,
        public bool $restricted,
        public bool $needsRoom,
        public ?string $error,
    ) {}
}
