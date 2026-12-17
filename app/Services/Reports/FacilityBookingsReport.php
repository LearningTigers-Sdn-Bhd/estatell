<?php

namespace App\Services\Reports;

use App\Data\Reports\FacilityBookingRow;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportSection;
use App\Data\Shared\BadgeData;
use App\Enums\FacilityBookingOwner;
use App\Enums\FacilityBookingStatus;
use App\Enums\RemarkKind;
use App\Enums\Tone;
use App\Enums\UnitStatus;
use App\Models\FacilityBooking;
use App\Models\FacilitySlotCrew;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Services\Facilities\ActivityRunSheet;
use App\Services\Guests\GuestParty;
use App\Services\Reservations\ReservationRoomBox;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The facility bookings from `from` to `to`, for the desk and the guides: who comes, how many, and where to find them.
 * Tentative and Confirmed by default; `facilityStatuses` picks others, Cancelled included. `facilityKind` keeps one kind,
 * and `facilityBookingOwner` keeps the bookings of room or of non-room reservations. Rows go by date, facility
 * (in its settings order) and start time. One section for each facility, date and time, with the quantity of its
 * Tentative and Confirmed bookings against the capacity. See docs/33-facilities/05-timeline-and-report.md#facility-bookings-report.
 */
class FacilityBookingsReport implements HasSections, Report
{
    public function __construct(private ReservationRoomBox $roomBox, private ActivityRunSheet $runSheet, private GuestParty $guestParty) {}

    /**
     * @param  list<int|string>|null  $rowKeys  Booking ids.
     * @return list<FacilityBookingRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $statuses = $filters->facilityStatuses === [] ? [FacilityBookingStatus::Tentative->value, FacilityBookingStatus::Confirmed->value] : $filters->facilityStatuses;
        $bookings = $this->query($property, $filters, $statuses)
            ->select('facility_bookings.*')
            ->when($filters->facilityBookingOwner !== null, fn (Builder $query) => $query->whereNotNull($filters->facilityBookingOwner === FacilityBookingOwner::Room ? 'facility_bookings.reservation_id' : 'facility_bookings.event_id'))
            ->when($rowKeys !== null, fn (Builder $query) => $query->whereIn('facility_bookings.id', array_map(intval(...), $rowKeys)))
            ->with(['facility', 'folio:id,number', 'event.payerGuest', 'event.payerCompany', 'reservation.booker', 'reservation.units:id,reservation_id,status,adults,children,arrival_date,departure_date', 'reservation.units.guests.guest', 'reservation.remarks' => fn ($query) => $query->whereIn('kind', [RemarkKind::Dietary, RemarkKind::Package])])
            ->orderBy('facility_bookings.booking_date')
            ->orderBy('facilities.position')
            ->orderBy('facility_bookings.starts_at')
            ->orderBy('facility_bookings.ends_at')
            ->orderBy('facility_bookings.id')
            ->get();
        $unitIds = $bookings->flatMap(fn (FacilityBooking $booking): array => $booking->reservation === null ? [] : $booking->reservation->units
            ->reject(fn (ReservationUnit $unit): bool => in_array($unit->status, [UnitStatus::Cancelled, UnitStatus::NoShow], true))
            ->modelKeys())->all();
        $rooms = $unitIds === [] ? [] : $this->roomBox->assignmentsForUnits(array_values($unitIds));
        $crews = $this->runSheet->crews($property, CarbonImmutable::parse($filters->from), CarbonImmutable::parse($filters->to));
        $sessionTotals = $filters->facilityBookingOwner === null ? [] : $this->sessionTotals($property, $filters, $statuses);

        return array_values($bookings->map(fn (FacilityBooking $booking): FacilityBookingRow => $this->row($booking, $rooms, $crews, $sessionTotals))->all());
    }

    /**
     * The property's bookings in the date range with the statuses, kind and facilities picked, joined to their facility.
     *
     * @param  list<string>  $statuses
     * @return Builder<FacilityBooking>
     */
    private function query(Property $property, ReportFilters $filters, array $statuses): Builder
    {
        return FacilityBooking::query()
            ->join('facilities', 'facilities.id', '=', 'facility_bookings.facility_id')
            ->where('facility_bookings.property_id', $property->id)
            ->whereBetween('facility_bookings.booking_date', [$filters->from, $filters->to])
            ->whereIn('facility_bookings.status', $statuses)
            ->when($filters->facilityKind !== null, fn (Builder $query) => $query->where('facilities.kind', $filters->facilityKind))
            ->when($filters->facilityIds !== [], fn (Builder $query) => $query->whereIn('facility_bookings.facility_id', $filters->facilityIds));
    }

    /**
     * The places booked in each section by room and non-room reservations together, so a section keeps its full total
     * while `facilityBookingOwner` hides one side. Keyed like `FacilityBookingRow::$section`. Cancelled never counts.
     *
     * @param  list<string>  $statuses
     * @return array<string, int>
     */
    private function sessionTotals(Property $property, ReportFilters $filters, array $statuses): array
    {
        return $this->query($property, $filters, $statuses)
            ->where('facility_bookings.status', '!=', FacilityBookingStatus::Cancelled->value)
            ->get(['facility_bookings.facility_id', 'facility_bookings.booking_date', 'facility_bookings.starts_at', 'facility_bookings.ends_at', 'facility_bookings.quantity'])
            ->groupBy(fn (FacilityBooking $booking): string => $this->section($booking))
            ->map(fn ($group): int => (int) $group->sum('quantity'))
            ->all();
    }

    /**
     * The section key of a booking: its facility, date and time.
     */
    private function section(FacilityBooking $booking): string
    {
        return $booking->facility_id.'|'.$booking->booking_date->toDateString().'|'.substr($booking->starts_at, 0, 5).'–'.substr($booking->ends_at, 0, 5);
    }

    /**
     * One section for each facility, date and time, in row order. The subtotal is "20 / 20 people": the quantity of the
     * Tentative and Confirmed bookings against the capacity, in warning colour when it is over.
     *
     * @param  list<FacilityBookingRow>  $rows
     * @return list<ReportSection>
     */
    public function sections(array $rows, ReportFilters $filters): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $groups[$row->section][] = $row;
        }

        return array_values(array_map(function (array $group): ReportSection {
            $first = $group[0];
            $booked = $first->sessionBooked ?? array_sum(array_map(fn (FacilityBookingRow $row): int => $row->counts ? $row->quantity : 0, $group));

            return new ReportSection(
                title: $first->facility.' · '.CarbonImmutable::parse($first->date)->format('j M').' · '.$first->time.($first->crew === null ? '' : ' · '.$first->crew),
                rowKeys: array_map(fn (FacilityBookingRow $row): int => $row->key, $group),
                subtotal: $booked.' / '.$first->capacity.' '.$first->unit,
                tone: $booked > $first->capacity ? Tone::Warning : null,
            );
        }, $groups));
    }

    /**
     * @param  array<int, string>  $rooms  The first night room of each live unit, by unit id.
     * @param  array<string, FacilitySlotCrew>  $crews  The guide, boatman and boat of each slot (`ActivityRunSheet::crews()`).
     * @param  array<string, int>  $sessionTotals  The full total of each section while one owner is kept (`sessionTotals()`).
     */
    private function row(FacilityBooking $booking, array $rooms, array $crews, array $sessionTotals): FacilityBookingRow
    {
        $slotCrew = $crews[$booking->booking_date->toDateString().'|'.$booking->facility_id.'|'.$booking->starts_at.'|'.$booking->ends_at] ?? null;
        $crew = $slotCrew === null ? [] : array_values(array_filter([
            $slotCrew->guide === null ? null : __('Guide: :name', ['name' => $slotCrew->guide->name]),
            $slotCrew->boatman === null ? null : __('Boatman: :name', ['name' => $slotCrew->boatman->name]),
            $slotCrew->boat === null ? null : __('Boat: :name', ['name' => $slotCrew->boat->name]),
        ]));
        $facility = $booking->facility;
        $event = $booking->event;
        $reservation = $booking->reservation;
        $time = substr($booking->starts_at, 0, 5).'–'.substr($booking->ends_at, 0, 5);
        $units = $facility->rate_basis->quantity($booking->starts_at, $booking->ends_at, $booking->quantity, $facility->booked_by, $booking->private);
        $roomList = $reservation === null ? [] : array_values(array_filter(array_map(
            fn (int $unitId): ?string => $rooms[$unitId] ?? null,
            $reservation->units->modelKeys(),
        )));
        $liveUnits = $reservation === null ? collect() : $reservation->units
            ->reject(fn (ReservationUnit $unit): bool => in_array($unit->status, [UnitStatus::Cancelled, UnitStatus::NoShow], true));

        return new FacilityBookingRow(
            key: $booking->id,
            date: $booking->booking_date->toDateString(),
            time: $time,
            facility: $facility->name,
            owner: $event->name ?? $reservation->booker->full_name ?? '',
            ref: $event !== null ? $event->number : ($roomList === [] ? (string) $reservation?->reference : implode(', ', $roomList)),
            quantity: $booking->quantity,
            status: BadgeData::fromFacilityBookingStatus($booking->status),
            phone: $event !== null ? ($event->payerGuest->phone ?? $event->payerCompany->contact_phone ?? null) : $reservation?->booker->phone,
            folio: $booking->folio->number,
            amount: $booking->unit_amount === null ? null : (string) BigDecimal::of($booking->unit_amount)->multipliedBy($units)->toScale(2),
            notes: $booking->private ? trim(__('Private').' '.$booking->notes) : $booking->notes,
            dietary: $reservation?->remarks->firstWhere('kind', RemarkKind::Dietary)?->body,
            section: $this->section($booking),
            capacity: $facility->capacity,
            unit: $facility->booked_by->unit($facility->capacity),
            counts: $booking->status !== FacilityBookingStatus::Cancelled,
            crew: $crew === [] ? null : implode(' · ', $crew),
            party: $reservation === null ? null : $this->guestParty->line($liveUnits, $booking->booking_date, $reservation->booker),
            package: $reservation?->remarks->firstWhere('kind', RemarkKind::Package)?->body,
            reservationId: $reservation?->id,
            eventId: $event?->id,
            reference: $event !== null ? $event->number : (string) $reservation?->reference,
            rooms: $roomList === [] ? null : implode(', ', $roomList),
            children: $booking->children,
            private: $booking->private,
            bookingNotes: $booking->notes,
            stayFrom: $event !== null ? $event->starts_on->toDateString() : $liveUnits->min(fn (ReservationUnit $unit): string => $unit->arrival_date->toDateString()),
            stayTo: $event !== null ? $event->ends_on->toDateString() : $liveUnits->max(fn (ReservationUnit $unit): string => $unit->departure_date->toDateString()),
            inHouse: $liveUnits->contains(fn (ReservationUnit $unit): bool => $unit->status === UnitStatus::CheckedIn),
            eventNotes: $event === null || blank($event->notes) ? null : $event->notes,
            guide: $slotCrew?->guide?->name,
            boatman: $slotCrew?->boatman?->name,
            boat: $slotCrew?->boat?->name,
            sessionBooked: $sessionTotals === [] ? null : ($sessionTotals[$this->section($booking)] ?? 0),
            facilityId: $booking->facility_id,
        );
    }
}
