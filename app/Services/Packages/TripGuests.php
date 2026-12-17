<?php

namespace App\Services\Packages;

use App\Data\Reservations\NewBookingGuestData;
use App\Http\Requests\Guests\GuestProfileRules;
use App\Models\Guest;
use App\Models\Reservation;

/**
 * The guests another stay of a trip starts with, copied from a reservation of the trip. Guests are kept per lodge, so
 * each stay gets its own copies with the same profile. Reads only.
 * See docs/09-packages/04-cross-property-packages.md#trips.
 */
class TripGuests
{
    /**
     * New guest tabs for a stay with `$units` units: the booker first, then the guests of each unit of `$from` on the
     * unit with the same position. Guests of a unit the new stay does not have are left off; staff add them on its
     * Guests tab.
     *
     * @return list<NewBookingGuestData>
     */
    public function copiesFor(Reservation $from, int $units): array
    {
        $from->loadMissing(['booker', 'units' => fn ($query) => $query->orderBy('id'), 'units.guests.guest']);
        $bookerUnit = $from->units->values()->search(fn ($unit): bool => $unit->guests->contains('guest_id', $from->booker_guest_id));
        $tabs = [new NewBookingGuestData(profile: $this->profileOf($from->booker), unitIndex: $bookerUnit !== false && $bookerUnit < $units ? $bookerUnit : null)];

        foreach ($from->units->values() as $position => $unit) {
            if ($position >= $units) {
                break;
            }

            foreach ($unit->guests as $unitGuest) {
                if ($unitGuest->guest_id !== $from->booker_guest_id) {
                    $tabs[] = new NewBookingGuestData(profile: $this->profileOf($unitGuest->guest), unitIndex: $position);
                }
            }
        }

        return $tabs;
    }

    /**
     * @return array<string, mixed>
     */
    private function profileOf(Guest $guest): array
    {
        return array_filter(
            array_intersect_key($guest->getAttributes(), array_flip(GuestProfileRules::FIELDS)),
            fn (mixed $value): bool => $value !== null,
        );
    }
}
