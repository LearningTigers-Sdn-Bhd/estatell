<?php

namespace App\Data\Packages;

use App\Services\Packages\PlannedPartsUpdate;
use Spatie\LaravelData\Data;

/** One package room or tour in the Update price parts Dialog. */
class PricePartsUpdateRowData extends Data
{
    /**
     * @param  array<string, string>  $parts  The new parts: amount by name.
     */
    public function __construct(
        public string $label,
        /** Why it stays as it is, or null when it changes. */
        public ?string $note,
        public bool $refused,
        public bool $charged,
        public array $parts,
        public ?string $oldTotal,
        public ?string $newTotal,
    ) {}

    public static function fromPlan(PlannedPartsUpdate $update): self
    {
        return new self(
            label: $update->label,
            note: $update->refusal ?? ($update->unchanged ? __('Already up to date.') : null),
            refused: $update->refusal !== null,
            charged: $update->charged,
            parts: $update->parts,
            oldTotal: $update->oldTotal === null ? null : (string) $update->oldTotal->getAmount(),
            newTotal: $update->newTotal === null ? null : (string) $update->newTotal->getAmount(),
        );
    }
}
