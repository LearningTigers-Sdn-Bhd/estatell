<?php

namespace App\Data\Registration;

use App\Models\RegistrationCard;
use App\Models\UnitGuest;
use Spatie\LaravelData\Data;

/**
 * One guest in the Guest menu of the staff card sheet, listed under the unit. `description` is the card's status.
 */
class RegistrationCardGuestData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
        public string $group,
        public string $description,
    ) {}

    /**
     * Expects `guest` and the `registrationCards` that are not void to be loaded. `$room` is set for a guest who stays in
     * more than one unit, so the name alone does not say which card it is.
     */
    public static function fromModel(UnitGuest $unitGuest, string $unitLabel, ?string $room = null): self
    {
        /** @var RegistrationCard|null $card */
        $card = $unitGuest->registrationCards->first();

        return new self(
            value: (string) $unitGuest->id,
            label: $unitGuest->guest->full_name.($room === null ? '' : ' · '.$room),
            group: $unitLabel,
            description: $card?->status->label() ?? __('No card yet'),
        );
    }
}
