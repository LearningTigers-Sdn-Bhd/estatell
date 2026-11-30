<?php

namespace App\Services\Transportation;

use App\Data\Transportation\TransportLegData;
use App\Enums\TransportChargeType;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\UnitTransportLeg;

/**
 * What differs between boat and road legs (Decision 9). `TransportMode::strategy()` picks the class. Reads only: the
 * leg Actions write what the plan says. See docs/24-transportation/07-transportation.md#strategy-classes.
 */
interface TransportStrategy
{
    /** @return list<TransportChargeType> The charge types of the mode, in picker order. */
    public function chargeTypes(): array;

    /** Whether a leg sets the unit's expected arrival or departure time. A mode that does has no legs on a day use unit. */
    public function setsUnitTime(): bool;

    /** Whether a run is removed when its last leg goes (a van run exists only for its legs; a boat sailing does not). */
    public function runEndsWithLastLeg(): bool;

    /**
     * Check the input against the property's routes and departures and work out what to write, or return the refusal
     * code. Runs inside the Action's transaction, with the unit row locked. `$existing` is the unit's leg in this mode
     * and direction, if any.
     */
    public function plan(Property $property, ReservationUnit $unit, TransportLegData $data, ?UnitTransportLeg $existing): LegPlan|LegRefusal;

    /** The charge item a leg adds, before the rate plan and own add-on checks: null for none. Load its route and departure. */
    public function chargeItemId(UnitTransportLeg $leg): ?int;
}
