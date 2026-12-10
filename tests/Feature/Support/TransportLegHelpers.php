<?php

use App\Data\Transportation\TransportLegData;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;

/**
 * A boat leg as the tests wrote boat trips before step 11 (`BoatTripData`): direction, charge type, departure, time,
 * note and the picked sailing.
 */
function boatLeg(TransportDirection $direction, TransportChargeType $mode, ?int $boatDepartureId = null, ?string $time = null, ?string $note = null, ?int $boatSailingId = null, bool $pickedSailing = false, ?int $routeId = null): TransportLegData
{
    return new TransportLegData(
        mode: TransportMode::Boat,
        direction: $direction,
        chargeType: $mode,
        routeId: $routeId,
        departureId: $boatDepartureId,
        time: $time,
        note: $note,
        sailingId: $boatSailingId,
        pickedSailing: $pickedSailing,
    );
}

/**
 * A road leg as the tests wrote transfers before step 11 (`UnitTransferInputData`).
 */
function roadLeg(TransportDirection $direction, TransportChargeType $mode, int $routeId, string $pickupTime, ?string $flightNumber = null, ?string $note = null, ?int $bags = null, int $part = 1, ?string $handoverNote = null): TransportLegData
{
    return new TransportLegData(
        mode: TransportMode::Road,
        direction: $direction,
        chargeType: $mode,
        routeId: $routeId,
        time: $pickupTime,
        flightNumber: $flightNumber,
        bags: $bags,
        note: $note,
        part: $part,
        handoverNote: $handoverNote,
    );
}
