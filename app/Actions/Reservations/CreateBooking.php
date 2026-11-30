<?php

namespace App\Actions\Reservations;

use App\Actions\FrontDesk\AutoAssignBookedUnit;
use App\Actions\Guests\CreateGuest;
use App\Actions\Guests\UpdateGuest;
use App\Actions\Transportation\SetTransportLeg;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewReservationData;
use App\Data\Reservations\UnitPickData;
use App\Enums\StayType;
use App\Models\Bed;
use App\Models\Guest;
use App\Models\Property;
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
        private CreateReservation $createReservation,
        private AttachGuest $attachGuest,
        private AssignRoom $assignRoom,
        private AssignBed $assignBed,
        private AutoAssignBookedUnit $autoAssignBookedUnit,
        private SetTransportLeg $setUnitTransfer,
    ) {}

    /**
     * Save what the booking form collected, in one transaction, by running the other Actions in this order: the guest
     * tabs (`CreateGuest` or `UpdateGuest`), `CreateReservation` with its lines, `AttachGuest` for each guest who stays,
     * then `AssignRoom` or `AssignBed` for each pick, then `AutoAssignBookedUnit` for each unit left without a room or
     * bed, then `SetTransportLeg` for each road transfer on each overnight unit (not for a past stay). It holds no rules of its own. When any step is refused, everything rolls back, including new guests and the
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
                    throw new BookingRefused(BookingResult::refused((string) $result->refusal, lineIndex: $result->lineIndex, date: $result->date, boatDirection: $result->boatDirection));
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
                    $this->setTransfers($actor, $data, $units);
                }

                return BookingResult::created($reservation);
            });
        } catch (BookingRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * The road transfers of the form, on every overnight unit, through `SetTransportLeg`, which adds the charge. A day
     * use unit has none.
     *
     * @param  Collection<int, ReservationUnit>  $units
     *
     * @throws BookingRefused
     */
    private function setTransfers(?User $actor, NewBookingData $data, Collection $units): void
    {
        foreach ($data->transfers as $transfer) {
            foreach ($units as $index => $unit) {
                if ($unit->stay_type === StayType::DayUse) {
                    continue;
                }

                $result = ($this->setUnitTransfer)($actor, $unit, $transfer);

                if ($result->isRefused()) {
                    throw new BookingRefused(BookingResult::refused((string) $result->refusal, unitIndex: $index, transferDirection: $transfer->direction->value));
                }
            }
        }
    }

    /**
     * @throws BookingRefused
     */
    private function resolveGuest(?User $actor, Property $property, NewBookingGuestData $tab, int $index): int
    {
        if ($tab->guestId === null) {
            if (trim((string) ($tab->profile['full_name'] ?? '')) === '') {
                throw new BookingRefused(BookingResult::refused(BookingResult::REFUSAL_GUEST_NAME_REQUIRED, guestIndex: $index));
            }

            return ($this->createGuest)($actor, $property, $tab->profile, identity: $tab->identity)->id;
        }

        if ($tab->updateProfile && $tab->profile !== []) {
            $guest = Guest::query()->where('property_id', $property->id)->find($tab->guestId);

            if ($guest === null || ! ($this->updateGuest)($actor, $guest, $tab->profile)) {
                throw new BookingRefused(BookingResult::refused(AttachGuestResult::REFUSAL_GUEST_NOT_FOUND, guestIndex: $index));
            }
        }

        return $tab->guestId;
    }

    /**
     * @param  array<int, int>  $guestIds
     * @param  Collection<int, ReservationUnit>  $units
     *
     * @throws BookingRefused
     */
    private function attachGuests(?User $actor, NewBookingData $data, array $guestIds, Collection $units): void
    {
        foreach ($data->guests as $index => $tab) {
            if ($tab->unitIndex === null) {
                continue;
            }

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
