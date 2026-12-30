<?php

namespace App\Services\Packages;

use App\Data\Reservations\NewBookingGuestData;
use App\Models\Reservation;

/**
 * The guests another stay of a trip starts with, taken from a reservation of the trip. Guests are kept per lodge, so
 * `BringGuestToProperty` finds or makes each guest at the new stay's lodge when it is booked. Reads only.
 * See docs/09-packages/04-cross-property-packages.md#trips.
 */
class TripGuests
{
    /**
     * Guest tabs for a stay with `$units` units: the booker first, then the guests of each unit of `$from` on the
     * unit with the same position. Guests of a unit the new stay does not have are left off; staff add them on its
     * Guests tab.
     *
     * @return list<NewBookingGuestData>
     */
    public function tabsFor(Reservation $from, int $units): array
    {
        $from->loadMissing(['units' => fn ($query) => $query->orderBy('id'), 'units.guests']);
        $bookerUnit = $from->units->values()->search(fn ($unit): bool => $unit->guests->contains('guest_id', $from->booker_guest_id));
        $tabs = [new NewBookingGuestData(tripGuestId: $from->booker_guest_id, unitIndex: $bookerUnit !== false && $bookerUnit < $units ? $bookerUnit : null)];

        foreach ($from->units->values() as $position => $unit) {
            if ($position >= $units) {
                break;
            }

            foreach ($unit->guests as $unitGuest) {
                if ($unitGuest->guest_id !== $from->booker_guest_id) {
                    $tabs[] = new NewBookingGuestData(tripGuestId: $unitGuest->guest_id, unitIndex: $position);
                }
            }
        }

        return $tabs;
    }
}
