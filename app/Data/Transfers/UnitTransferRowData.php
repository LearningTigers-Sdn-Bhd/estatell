<?php

namespace App\Data\Transfers;

use App\Enums\TransferMode;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Models\ReservationUnit;
use App\Models\TransportCrewMember;
use App\Models\UnitTransfer;
use Spatie\LaravelData\Data;

/**
 * One row of the reservation Transfers tab: a unit and a direction, and its transfer when set (otherwise the transfer
 * fields are null). `date` is the unit's arrival date (In) or departure date (Out). Load the transfer with
 * `transportRoute`, `transportRun.vehicle` and `transportRun.crew`.
 */
class UnitTransferRowData extends Data
{
    public function __construct(
        public int $unitId,
        public string $unitLabel,
        public TransportDirection $direction,
        public string $directionLabel,
        public string $date,
        public ?TransferMode $mode,
        public ?string $modeLabel,
        public ?int $routeId,
        public ?string $routeName,
        public ?string $pickupTime,
        public ?string $flightNumber,
        public ?int $bags,
        public ?string $note,
        public ?string $vehicle,
        public ?string $driver,
        public bool $canEdit,
    ) {}

    public static function fromUnit(ReservationUnit $unit, string $unitLabel, TransportDirection $direction, ?UnitTransfer $transfer, bool $canEdit): self
    {
        $driver = $transfer?->transportRun?->crew->first(fn (TransportCrewMember $member): bool => (bool) $member->pivot->in_charge);

        return new self(
            unitId: $unit->id,
            unitLabel: $unitLabel,
            direction: $direction,
            directionLabel: $direction->label(TransportMode::Road),
            date: ($direction === TransportDirection::In ? $unit->arrival_date : $unit->departure_date)->toDateString(),
            mode: $transfer?->charge_type,
            modeLabel: $transfer?->charge_type->label(),
            routeId: $transfer?->transport_route_id,
            routeName: $transfer?->transportRoute->name,
            pickupTime: $transfer === null ? null : substr($transfer->pickup_time, 0, 5),
            flightNumber: $transfer?->flight_number,
            bags: $transfer?->bags,
            note: $transfer?->note,
            vehicle: $transfer?->transportRun?->vehicle?->name,
            driver: $driver === null ? null : ($driver->works_for === null ? $driver->name : "{$driver->name} ({$driver->works_for})"),
            canEdit: $canEdit,
        );
    }
}
