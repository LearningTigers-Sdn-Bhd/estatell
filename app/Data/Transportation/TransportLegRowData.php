<?php

namespace App\Data\Transportation;

use App\Actions\Transportation\SetTransportLeg;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\ReservationUnit;
use App\Models\TransportCrewMember;
use App\Models\UnitTransportLeg;
use Spatie\LaravelData\Data;

/**
 * One row of the reservation Transport tab: a unit, a mode and a direction, and its leg when set (otherwise the leg
 * fields are null). `date` is the unit's arrival date (In) or departure date (Out). `time` is the boat's property-side
 * time (the unit's time), or the van's pick-up time. `run` is the van and driver, or the boat. `price` is the fare the
 * leg adds, "Speedboat · 50.00". `needsRoute` is a charter with no route yet: staff pick one. Load the leg with
 * `transportRoute`, `boatDeparture.route`, `transportRun.vehicle` and `transportRun.crew`.
 *
 * A transfer in parts has a row per part: `part` and `partCount` ("Part 1 of 2"), and the `handoverNote`. `canAddPart`
 * is on the last part of a set road transfer, below five parts. See docs/24-transportation/11-multi-leg-transfers.md.
 */
class TransportLegRowData extends Data
{
    public function __construct(
        public int $unitId,
        public string $unitLabel,
        public TransportMode $mode,
        public TransportDirection $direction,
        public string $directionLabel,
        public string $date,
        public ?TransportChargeType $chargeType,
        public ?string $chargeTypeLabel,
        public ?int $routeId,
        public ?string $routeName,
        public ?int $departureId,
        public ?string $departureLabel,
        public bool $departureAvailable,
        public ?string $time,
        public ?string $flightNumber,
        public ?int $bags,
        public ?string $note,
        public ?string $run,
        public ?string $price,
        public bool $needsRoute,
        public bool $canEdit,
        public int $part,
        public int $partCount,
        public ?string $handoverNote,
        public bool $canAddPart,
    ) {}

    public static function fromLeg(ReservationUnit $unit, string $unitLabel, TransportMode $mode, TransportDirection $direction, ?UnitTransportLeg $leg, ?string $price, bool $canEdit, ?string $defaultBoat, int $partCount = 1): self
    {
        $part = $leg === null ? 1 : $leg->part;
        $departure = $leg?->boatDeparture;
        $route = $leg->transportRoute ?? $departure?->route;
        $driver = $leg?->transportRun?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge);
        $time = match (true) {
            $leg === null => null,
            $mode === TransportMode::Road => substr((string) $leg->pickup_time, 0, 5),
            default => substr((string) $unit->{$direction->unitTimeColumn()}, 0, 5) ?: null,
        };
        $run = match ($mode) {
            TransportMode::Road => implode(' · ', array_filter([
                $leg?->transportRun?->vehicle?->name,
                $driver === null ? null : ($driver->works_for === null ? $driver->name : "{$driver->name} ({$driver->works_for})"),
            ])) ?: null,
            TransportMode::Boat => $leg->transportRun->vehicle->name ?? $defaultBoat,
        };

        return new self(
            unitId: $unit->id,
            unitLabel: $unitLabel,
            mode: $mode,
            direction: $direction,
            directionLabel: $direction->label($mode),
            date: $unit->{$direction->tripDateColumn()}->toDateString(),
            chargeType: $leg?->charge_type,
            chargeTypeLabel: $leg?->charge_type->label($mode),
            routeId: $route?->id,
            routeName: $route?->name,
            departureId: $departure?->id,
            departureLabel: $departure === null ? null : substr($departure->leaves_at, 0, 5).' → '.substr($departure->arrives_at, 0, 5),
            departureAvailable: $departure === null || $departure->active,
            time: $time,
            flightNumber: $leg?->flight_number,
            bags: $leg?->bags,
            note: $leg?->note,
            run: $run,
            price: $price,
            needsRoute: $leg !== null && $mode === TransportMode::Boat && $leg->charge_type === TransportChargeType::Private && $leg->transport_route_id === null,
            canEdit: $canEdit,
            part: $part,
            partCount: $partCount,
            handoverNote: $leg?->handover_note,
            canAddPart: $canEdit && $leg !== null && $mode === TransportMode::Road && $part === $partCount && $part < SetTransportLeg::MAX_PARTS,
        );
    }
}
