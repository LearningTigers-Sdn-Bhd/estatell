<?php

namespace App\Data\Transfers;

use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\TransportCrewMember;
use App\Models\UnitTransportLeg;
use App\Services\Transfers\TransferRunSheet;
use Spatie\LaravelData\Data;

/**
 * One transfer on the run sheet. `runId` is its stored van run, null when it has no van or driver; `guideId` is the run's crew member not in charge. `guest` is the lead
 * guest (the unit's primary guest, else its first guest, else the booker: the manifest rule), or null when the user may
 * not see guests. `unit` is the room number or bed of the night the direction needs, else the room type. Load the
 * transfer with `transportRoute`, `transportRun.crew` and the unit with `reservation.booker`, `roomType` and
 * `guests.guest`.
 *
 * `date` is the unit's arrival date (In) or departure date (Out). `destination` is where the van ends: the lodge going
 * in, the route's place going out.
 *
 * A transfer in parts shows each part as its own row: `part` of `partCount` ("Part 1 of 2") and its `handoverNote`.
 * See docs/24-transportation/11-multi-leg-transfers.md.
 */
class TransferRunRowData extends Data
{
    public function __construct(
        public int $id,
        public int $reservationId,
        public int $unitId,
        public string $reference,
        public ?string $guest,
        public TransportDirection $direction,
        public string $directionLabel,
        public TransportChargeType $mode,
        public string $modeLabel,
        public string $routeName,
        public string $place,
        public ?int $minutes,
        public string $pickupTime,
        public string $unit,
        public int $adults,
        public int $children,
        public int $pax,
        public ?int $bags,
        public bool $ticked,
        public ?string $flightNumber,
        public ?string $note,
        public ?int $runId,
        public ?int $vehicleId,
        public ?int $driverId,
        public ?int $guideId,
        public int $part,
        public int $partCount,
        public ?string $handoverNote,
        public string $date,
        public string $destination,
    ) {}

    public static function fromModel(UnitTransportLeg $transfer, ?string $room, bool $canViewGuest, int $partCount, string $lodge): self
    {
        $unit = $transfer->reservationUnit;
        $occupant = ($unit->guests->firstWhere('is_primary', true) ?? $unit->guests->first())->guest ?? $unit->reservation->booker;
        $route = $transfer->transportRoute;

        return new self(
            id: $transfer->id,
            reservationId: $unit->reservation_id,
            unitId: $unit->id,
            reference: $unit->reservation->reference,
            guest: $canViewGuest ? $occupant->full_name : null,
            direction: $transfer->direction,
            directionLabel: $transfer->direction->label(TransportMode::Road),
            mode: $transfer->charge_type,
            modeLabel: $transfer->charge_type->label($transfer->mode),
            routeName: $route->name,
            place: $route->place,
            minutes: $route->minutes,
            pickupTime: substr($transfer->pickup_time, 0, 5),
            unit: $room ?? $unit->roomType->name,
            adults: $unit->adults,
            children: $unit->children,
            pax: $unit->adults + $unit->children,
            bags: $transfer->bags,
            ticked: $transfer->ticked_at !== null,
            flightNumber: $transfer->flight_number,
            note: $transfer->note,
            runId: $transfer->transport_run_id,
            vehicleId: $transfer->transportRun?->vehicle_id,
            driverId: $transfer->transportRun?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge)?->id,
            guideId: $transfer->transportRun?->crew->first(fn (TransportCrewMember $member): bool => ! $member->pivot->in_charge)?->id,
            part: $transfer->part,
            partCount: max($partCount, $transfer->part),
            handoverNote: $transfer->handover_note,
            date: TransferRunSheet::dateOf($transfer),
            destination: $transfer->direction === TransportDirection::In ? $lodge : $route->place,
        );
    }
}
