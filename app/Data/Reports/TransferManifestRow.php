<?php

namespace App\Data\Reports;

use App\Data\Facilities\ActivityVanBookingData;
use App\Data\Transfers\ActivityTripData;
use App\Enums\TransportMode;
use App\Models\ReservationUnit;
use App\Models\TransportCrewMember;
use App\Models\TransportRun;
use App\Models\UnitTransportLeg;
use Spatie\LaravelData\Data;

/**
 * One transfer of the Transfer manifest: a room's road transfer in or out on the date. The property names are the column
 * keys of `ReportKey::TransferManifest`. `key` is the transfer id. `vehicle_id`, `driver_id` and `date` (`Y-m-d`) group the
 * row into its section (one per date, vehicle and driver); they are not columns. `lead_guest` and `phone` are null when the user may not
 * see guests, as on the run sheet, and so is `party`, everyone in the room (`GuestParty`). `part` is "1 of 2" on a
 * transfer in parts (empty otherwise), and `handover` where that part meets the one before.
 * See docs/24-transportation/11-multi-leg-transfers.md.
 */
class TransferManifestRow extends Data implements ReportRow
{
    /** The key of an activity trip's row is this and the booking id; a leg's key is its id. */
    public const string ACTIVITY_KEY_PREFIX = 'activity-';

    public function __construct(
        public int|string $key,
        public string $pickup,
        public string $direction,
        public string $route,
        public string $place,
        public string $unit,
        public ?string $lead_guest,
        public ?string $phone,
        public ?string $party,
        public int $adults,
        public int $children,
        public int $total,
        public ?int $bags,
        public ?string $flight,
        public string $mode,
        public ?string $vehicle,
        public ?string $driver,
        public string $reservation,
        public ?string $note,
        public ?int $vehicle_id = null,
        public ?int $driver_id = null,
        public ?string $part = null,
        public ?string $handover = null,
        public ?string $date = null,
    ) {}

    /**
     * The row of one transfer. The lead guest is the unit's primary guest, else its first guest, else the booker (the
     * Boat manifest rule). Load the transfer with `transportRoute`, `transportRun.vehicle` and `transportRun.crew`, and the unit
     * with `reservation.booker`, `roomType` and `guests.guest`.
     *
     * @param  string|null  $room  The room number or bed label of the night the direction needs, when one is assigned.
     */
    public static function fromModel(UnitTransportLeg $transfer, ReservationUnit $unit, ?string $room, bool $canViewGuest, ?string $party = null, int $partCount = 1, ?string $date = null): self
    {
        $partCount = max($partCount, $transfer->part);

        $occupant = ($unit->guests->firstWhere('is_primary', true) ?? $unit->guests->first())->guest ?? $unit->reservation->booker;
        $route = $transfer->transportRoute;
        $vehicle = $transfer->transportRun?->vehicle;
        $driver = $transfer->transportRun?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge);

        return new self(
            key: $transfer->id,
            pickup: substr($transfer->pickup_time, 0, 5),
            direction: $transfer->direction->label(TransportMode::Road),
            route: $route->name,
            place: $route->place,
            unit: $room ?? $unit->roomType->name,
            lead_guest: $canViewGuest ? $occupant->full_name : null,
            phone: $canViewGuest ? $occupant->phone : null,
            party: $canViewGuest ? $party : null,
            adults: $unit->adults,
            children: $unit->children,
            total: $unit->adults + $unit->children,
            bags: $transfer->bags,
            flight: $transfer->flight_number,
            mode: $transfer->charge_type->label($transfer->mode),
            vehicle: $vehicle === null ? null : ($vehicle->registration === null ? $vehicle->name : "{$vehicle->name} · {$vehicle->registration}"),
            driver: $driver === null ? null : ($driver->works_for === null ? $driver->name : "{$driver->name} ({$driver->works_for})"),
            reservation: $unit->reservation->reference,
            note: $transfer->note,
            vehicle_id: $vehicle?->id,
            driver_id: $driver?->id,
            part: $partCount > 1 ? __(':part of :count', ['part' => $transfer->part, 'count' => $partCount]) : null,
            handover: $transfer->handover_note,
            date: $date,
        );
    }

    /**
     * The row of one booking of an activity trip ([Activity trips](docs/24-transportation/12-activity-trips.md)): its key
     * is `activity-{booking id}`, the direction and type read "Activity", the route is the activity and the place the
     * lodge, where the van starts. `$run` is the trip's van run, loaded with `vehicle` and `crew`, or null with no van yet.
     */
    public static function fromActivityTrip(ActivityTripData $trip, ActivityVanBookingData $booking, ?TransportRun $run, string $lodge): self
    {
        $vehicle = $run?->vehicle;
        $driver = $run?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge);

        return new self(
            key: self::ACTIVITY_KEY_PREFIX.$booking->id,
            pickup: $trip->leavesAt,
            direction: __('Activity'),
            route: $trip->activity,
            place: $lodge,
            unit: $booking->rooms ?? ($booking->eventId === null ? '' : __('Non-room')),
            lead_guest: $booking->owner,
            phone: $booking->phone,
            party: null,
            adults: $booking->adults,
            children: $booking->children,
            total: $booking->pax,
            bags: null,
            flight: null,
            mode: __('Activity'),
            vehicle: $vehicle === null ? null : ($vehicle->registration === null ? $vehicle->name : "{$vehicle->name} · {$vehicle->registration}"),
            driver: $driver === null ? null : ($driver->works_for === null ? $driver->name : "{$driver->name} ({$driver->works_for})"),
            reservation: $booking->reference,
            note: $booking->notes,
            vehicle_id: $vehicle?->id,
            driver_id: $driver?->id,
            date: $trip->date,
        );
    }

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return array_map(fn (int|float|string $value): string => (string) $value, $this->values());
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return [
            'pickup' => $this->pickup,
            'direction' => $this->direction,
            'part' => $this->part ?? '',
            'route' => $this->route,
            'place' => $this->place,
            'handover' => $this->handover ?? '',
            'unit' => $this->unit,
            'lead_guest' => $this->lead_guest ?? '',
            'phone' => $this->phone ?? '',
            'party' => $this->party ?? '',
            'adults' => $this->adults,
            'children' => $this->children,
            'total' => $this->total,
            'bags' => $this->bags ?? '',
            'flight' => $this->flight ?? '',
            'mode' => $this->mode,
            'vehicle' => $this->vehicle ?? '',
            'driver' => $this->driver ?? '',
            'reservation' => $this->reservation,
            'note' => $this->note ?? '',
        ];
    }
}
