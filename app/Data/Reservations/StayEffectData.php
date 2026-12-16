<?php

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;

/**
 * One activity booking or dated add-on a Change dates preview lists (`StayChangePreview`): what the system suggests
 * (`outcome` move, keep, cancel or remove, with `to` for a move) and the line that says so. With `editable`, staff can
 * pick another outcome or date in the form (`StayChoices`). `earliest` and `latest` bound the date they can pick: an
 * add-on stays inside the new stay, an activity can go to any date from the business date. A booking already on the
 * folio is not editable.
 */
class StayEffectData extends Data
{
    public function __construct(
        /** `activity` or `add_on`. */
        public string $kind,
        public int $id,
        /** "{name} · {date}". */
        public string $label,
        /** The booking's or add-on's date now, `Y-m-d`. */
        public string $date,
        /** `move`, `keep`, `cancel` or `remove`. */
        public string $outcome,
        public ?string $to,
        public string $line,
        public bool $editable,
        public ?string $earliest,
        public ?string $latest,
    ) {}
}
