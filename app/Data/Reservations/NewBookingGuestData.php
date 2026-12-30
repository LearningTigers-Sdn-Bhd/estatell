<?php

namespace App\Data\Reservations;

use App\Data\Guests\IdentityDocumentInputData;
use Spatie\LaravelData\Data;

/**
 * One guest tab of the booking form. The first tab is the booker. `guestId` links an existing guest; null creates one
 * from `profile`. `updateProfile` saves `profile` onto a linked guest. `unitIndex` is the unit the guest stays in,
 * counting the units in the order the lines add them (a Bed line adds one unit for each bed). Null means not staying,
 * which only the booker may be. `identity` is an ID typed for a new guest, saved as its first ID document.
 * `tripGuestId` is a guest of another stay of the trip, who may be at another property (`BringGuestToProperty`); only the
 * trip Actions set it, and then `guestId` and `profile` are empty. See
 * docs/12-reservations/05-booking-form.md.
 */
class NewBookingGuestData extends Data
{
    /**
     * @param  array<string, mixed>  $profile  Validated profile fields, as `GuestRequest::profileAttributes()` returns them.
     */
    public function __construct(
        public ?int $guestId = null,
        public array $profile = [],
        public bool $updateProfile = false,
        public ?int $unitIndex = null,
        public ?IdentityDocumentInputData $identity = null,
        public ?int $tripGuestId = null,
    ) {}
}
