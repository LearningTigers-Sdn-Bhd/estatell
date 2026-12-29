<?php

namespace App\Actions\Reservations;

use App\Actions\Facilities\BookPackageActivities;
use App\Actions\FrontDesk\AutoAssignBookedUnit;
use App\Actions\Guests\BringGuestToProperty;
use App\Actions\Guests\CreateGuest;
use App\Actions\Guests\PickGroupGuest;
use App\Actions\Guests\UpdateGuest;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewReservationData;
use App\Data\Reservations\UnitPickData;
use App\Models\Bed;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CreateBooking
{
    public function __construct(
        private CreateGuest $createGuest,
        private UpdateGuest $updateGuest,
        private BringGuestToProperty $bringGuestToProperty,
        private PickGroupGuest $pickGroupGuest,
        private CreateReservation $createReservation,
        private AttachGuest $attachGuest,
        private AssignRoom $assignRoom,
        private AssignBed $assignBed,
        private AutoAssignBookedUnit $autoAssignBookedUnit,
        private BookPackageActivities $bookPackageActivities,
    ) {}

    /**
     * Save what the booking form collected, in one transaction, by running the other Actions in this order: the guest
     * tabs (`CreateGuest`, `UpdateGuest` or `BringGuestToProperty`), `CreateReservation` with its lines, `AttachGuest` for each guest who stays,
     * then `AssignRoom` or `AssignBed` for each pick, then `AutoAssignBookedUnit` for each unit left without a room or
     * bed, then `BookPackageActivities` for the ticked package activities (not for a past stay; activities need a staff
     * actor). Each unit's boat and road legs are set by `AddUnit` inside `CreateReservation`. It holds no rules of its
     * own. When any step is refused, everything rolls back, including new guests and the
     * reference number, and the result names the step; auto-assign finding nothing free is not a refusal.
     * `$fromChannel` and `$allowPastArrival` (past and migrated stays) are passed to `CreateReservation`. A past stay is
     * not auto-assigned, and neither is a booking with `$autoAssignRooms` off (the wastays replay, which sets its own
     * rooms). Permissions for creating guests are checked by the caller. `$actor` is null when no staff member books (the
     * booking engine): every rule still applies, nothing can be overridden, and the log has no causer.
     * See docs/12-reservations/05-booking-form.md.
     */
    public function __invoke(?User $actor, Property $property, NewBookingData $data, bool $fromChannel = false, bool $allowPastArrival = false, bool $autoAssignRooms = true): BookingResult
    {
        if ($data->guests === []) {
            return BookingResult::refused(BookingResult::REFUSAL_BOOKER_REQUIRED);
        }

        try {
            return DB::transaction(function () use ($actor, $property, $data, $fromChannel, $allowPastArrival, $autoAssignRooms): BookingResult {
                $guestIds = [];

                foreach ($data->guests as $index => $tab) {
                    $guestIds[$index] = $this->resolveGuest($actor, $property, $tab, $index);
                }

                $result = ($this->createReservation)($actor, $property, new NewReservationData(
                    bookerGuestId: $guestIds[0],
                    bookingSource: $data->bookingSource,
                    units: $data->units,
                    billingMode: $data->billingMode,
                    collectedTaxesPayer: $data->collectedTaxesPayer,
                    externalReference: $data->externalReference,
                    companyId: $data->companyId,
                    creditOverrideReason: $data->creditOverrideReason,
                    groupName: $data->groupName,
                    notes: $data->notes,
                    salesPersonId: $data->salesPersonId,
                    marketSegmentId: $data->marketSegmentId,
                    remarks: $data->remarks,
                ), $fromChannel, $allowPastArrival);

                if ($result->isRefused()) {
                    throw new BookingRefused(BookingResult::refused((string) $result->refusal, lineIndex: $result->lineIndex, date: $result->date, leg: $result->leg, detail: $result->detail));
                }

                $reservation = $result->reservation;
                $units = $reservation->units()->orderBy('id')->get()->values();

                $this->attachGuests($actor, $data, $guestIds, $units);
                $this->assignPicks($actor, $property, $data, $units);

                if ($autoAssignRooms && ! $allowPastArrival) {
                    foreach ($units as $unit) {
                        ($this->autoAssignBookedUnit)($actor, $unit);
                    }
                }

                if (! $allowPastArrival) {
                    $this->bookActivities($actor, $data, $reservation);
                }

                return BookingResult::created($reservation);
            });
        } catch (BookingRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * The ticked package activities, through `BookPackageActivities`. A booking with no staff actor (the booking engine)
     * books none.
     *
     * @throws BookingRefused
     */
    private function bookActivities(?User $actor, NewBookingData $data, Reservation $reservation): void
    {
        if ($actor === null || $data->activities === []) {
            return;
        }

        $refused = ($this->bookPackageActivities)($actor, $reservation, $data->activities);

        if ($refused !== null) {
            throw new BookingRefused(BookingResult::activityRefused((string) $refused['result']->refusal, $refused['index'], $refused['result']->facilityName));
        }
    }

    /**
     * @throws BookingRefused
     */
    private function resolveGuest(?User $actor, Property $property, NewBookingGuestData $tab, int $index): int
    {
        if ($tab->tripGuestId !== null) {
            return ($this->bringGuestToProperty)($actor, Guest::query()->findOrFail($tab->tripGuestId), $property)->id;
        }

        if ($tab->guestId === null) {
            if (trim((string) ($tab->profile['full_name'] ?? '')) === '') {
                throw new BookingRefused(BookingResult::refused(BookingResult::REFUSAL_GUEST_NAME_REQUIRED, guestIndex: $index));
            }

            return ($this->createGuest)($actor, $property, $tab->profile, identity: $tab->identity)->id;
        }

        // A guest picked from another property of the group is added here first.
        $guestId = ($this->pickGroupGuest)($actor, $property, $tab->guestId)->id ?? $tab->guestId;

        if ($tab->updateProfile && $tab->profile !== []) {
            $guest = Guest::query()->where('property_id', $property->id)->find($guestId);

            if ($guest === null || ! ($this->updateGuest)($actor, $guest, $tab->profile)) {
                throw new BookingRefused(BookingResult::refused(AttachGuestResult::REFUSAL_GUEST_NOT_FOUND, guestIndex: $index));
            }
        }

        return $guestId;
    }

    /**
     * @param  array<int, int>  $guestIds
     * @param  Collection<int, ReservationUnit>  $units
     *
     * @throws BookingRefused
     */
    private function attachGuests(?User $actor, NewBookingData $data, array $guestIds, Collection $units): void
    {
        $attached = [];

        foreach ($data->guests as $index => $tab) {
            if ($tab->unitIndex === null) {
                continue;
            }

            $place = $tab->unitIndex.':'.$guestIds[$index];

            // Two trip guests can be one guest here, when this property merged them.
            if ($tab->tripGuestId !== null && isset($attached[$place])) {
                continue;
            }

            $attached[$place] = true;

            $unit = $units->get($tab->unitIndex);

            if ($unit === null) {
                throw new BookingRefused(BookingResult::refused(BookingResult::REFUSAL_UNIT_NOT_FOUND, guestIndex: $index, unitIndex: $tab->unitIndex));
            }

            $result = ($this->attachGuest)($actor, $unit, Guest::query()->findOrFail($guestIds[$index]));

            if ($result->isRefused()) {
                throw new BookingRefused(BookingResult::refused((string) $result->refusal, guestIndex: $index, unitIndex: $tab->unitIndex));
            }
        }
    }

    /**
     * @param  Collection<int, ReservationUnit>  $units
     *
     * @throws BookingRefused
     */
    private function assignPicks(?User $actor, Property $property, NewBookingData $data, Collection $units): void
    {
        foreach ($data->picks as $pick) {
            if ($pick->roomId === null && $pick->bedId === null) {
                continue;
            }

            $unit = $units->get($pick->unitIndex);

            if ($unit === null) {
                throw new BookingRefused(BookingResult::refused(BookingResult::REFUSAL_UNIT_NOT_FOUND, unitIndex: $pick->unitIndex));
            }

            $result = $this->assign($actor, $property, $unit, $pick);

            if ($result->isRefused()) {
                throw new BookingRefused(BookingResult::refused((string) $result->refusal, unitIndex: $pick->unitIndex, date: $result->date));
            }
        }
    }

    private function assign(?User $actor, Property $property, ReservationUnit $unit, UnitPickData $pick): AssignmentResult
    {
        if ($pick->roomId !== null) {
            $room = Room::query()->where('property_id', $property->id)->find($pick->roomId);

            return $room === null
                ? AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_NOT_FOUND)
                : ($this->assignRoom)($actor, $unit, $room);
        }

        $bed = Bed::query()->whereHas('room', fn ($rooms) => $rooms->where('property_id', $property->id))->find($pick->bedId);

        return $bed === null
            ? AssignmentResult::refused(AssignmentResult::REFUSAL_BED_NOT_FOUND)
            : ($this->assignBed)($actor, $unit, $bed);
    }
}
