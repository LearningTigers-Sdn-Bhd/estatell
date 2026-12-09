<?php

namespace App\Data\Transportation;

use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use Illuminate\Support\Arr;
use Spatie\LaravelData\Data;

/**
 * One leg as staff set it: its mode, direction and charge type, and the fields of that mode. `SetTransportLeg` checks
 * it against the unit, the route and the departure. Replaced `BoatTripData` and `UnitTransferInputData` in step 11.
 *
 * - Boat per person: `departureId`. `pickedSailing` says it also names its boat on the trip date (`sailingId`, null for
 *   the main sailing); without it the leg keeps its boat while the departure stays the same.
 * - Boat private (charter): `routeId` (a boat route) and `time`. Boat own: `time`.
 * - Road: `routeId`, `time` (the pick-up time), `flightNumber` and `bags`, and for a transfer in parts its `part` (1 to
 *   5, in travel order) and `handoverNote`. A boat leg is always part 1 with no handover note.
 *
 * `time` is `H:i`. See docs/24-transportation/06-legs.md#transport-tab.
 */
class TransportLegData extends Data
{
    public function __construct(
        public TransportMode $mode,
        public TransportDirection $direction,
        public TransportChargeType $chargeType,
        public ?int $routeId = null,
        public ?int $departureId = null,
        public ?string $time = null,
        public ?string $flightNumber = null,
        public ?int $bags = null,
        public ?string $note = null,
        public ?int $sailingId = null,
        public bool $pickedSailing = false,
        public int $part = 1,
        public ?string $handoverNote = null,
    ) {}

    /**
     * A leg as the Transport tab and the booking form send it (`charge_type`, `transport_route_id`,
     * `transport_departure_id`, `boat_sailing_id`, `time`, `flight_number`, `bags`, `note`, `part`, `handover_note`). A
     * scheduled boat keeps only its departure and sailing; any other leg keeps no departure. Road fields, the part and the
     * handover note stay on road legs only.
     *
     * @param  array<array-key, mixed>  $input  Validated request input.
     */
    public static function fromInput(array $input, TransportMode $mode, TransportDirection $direction): self
    {
        $chargeType = TransportChargeType::from(Arr::string($input, 'charge_type'));
        $scheduled = $mode === TransportMode::Boat && $chargeType === TransportChargeType::PerPerson;
        $road = $mode === TransportMode::Road;

        return new self(
            mode: $mode,
            direction: $direction,
            chargeType: $chargeType,
            routeId: $scheduled ? null : self::optionalInt($input, 'transport_route_id'),
            departureId: $scheduled ? self::optionalInt($input, 'transport_departure_id') : null,
            time: $scheduled ? null : self::optionalString($input, 'time'),
            flightNumber: $road ? self::optionalString($input, 'flight_number') : null,
            bags: $road ? self::optionalInt($input, 'bags') : null,
            note: self::optionalString($input, 'note'),
            sailingId: $scheduled ? self::optionalInt($input, 'boat_sailing_id') : null,
            pickedSailing: $scheduled && array_key_exists('boat_sailing_id', $input),
            part: $road ? (self::optionalInt($input, 'part') ?? 1) : 1,
            handoverNote: $road ? self::optionalString($input, 'handover_note') : null,
        );
    }

    /**
     * A boat leg from the booking form, the portal or Set boats (`mode`, `boat_departure_id`, `boat_sailing_id`, `time`,
     * `note`, and `transport_route_id` for a charter). A per person leg keeps no time; any other keeps no departure.
     *
     * @param  array<array-key, mixed>  $input  Validated request input.
     */
    public static function fromBoatInput(array $input, TransportDirection $direction): self
    {
        $chargeType = TransportChargeType::from(Arr::string($input, 'mode'));
        $scheduled = $chargeType === TransportChargeType::PerPerson;

        return new self(
            mode: TransportMode::Boat,
            direction: $direction,
            chargeType: $chargeType,
            routeId: $chargeType === TransportChargeType::Private ? self::optionalInt($input, 'transport_route_id') : null,
            departureId: $scheduled ? self::optionalInt($input, 'boat_departure_id') : null,
            time: $scheduled ? null : self::optionalString($input, 'time'),
            note: self::optionalString($input, 'note'),
            sailingId: $scheduled ? self::optionalInt($input, 'boat_sailing_id') : null,
            pickedSailing: $scheduled && array_key_exists('boat_sailing_id', $input),
        );
    }

    /**
     * A road leg from the booking form or the portal (`mode`, `transfer_route_id`, `pickup_time`, `flight_number`, `bags`).
     *
     * @param  array<array-key, mixed>  $input  Validated request input.
     */
    public static function fromRoadInput(array $input, TransportDirection $direction): self
    {
        return new self(
            mode: TransportMode::Road,
            direction: $direction,
            chargeType: TransportChargeType::from(Arr::string($input, 'mode')),
            routeId: self::optionalInt($input, 'transfer_route_id'),
            time: self::optionalString($input, 'pickup_time'),
            flightNumber: self::optionalString($input, 'flight_number'),
            bags: self::optionalInt($input, 'bags'),
            note: self::optionalString($input, 'note'),
        );
    }

    /** @param  array<array-key, mixed>  $input */
    private static function optionalInt(array $input, string $key): ?int
    {
        $value = $input[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /** @param  array<array-key, mixed>  $input */
    private static function optionalString(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
