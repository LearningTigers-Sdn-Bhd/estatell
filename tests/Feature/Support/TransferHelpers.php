<?php

use App\Actions\Transfers\PlaceTransferOnRun;
use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Enums\TransportDirection;
use App\Enums\UnitStatus;
use App\Features\Transportation;
use App\Models\BusinessDate;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransportRoute;
use App\Models\UnitTransfer;
use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * An owner, a live property with the Transfers feature on, a business date of 10 Oct 2026, a reservation and one
 * confirmed unit of 2 adults and 1 child that arrives 20 Oct and leaves 23 Oct. Routes: the airport in, with a shared
 * price of 40.00 per guest and a private price of 150.00 per stay, and the airport out with no prices.
 *
 * @return array{owner: User, property: Property, reservation: Reservation, unit: ReservationUnit, in: TransportRoute, out: TransportRoute, shared: ChargeItem, private: ChargeItem}
 */
function transferFixture(bool $featureOn = true): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-10']);

    if ($featureOn) {
        Feature::for($property)->activate(Transportation::class, ['road']);
    }

    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $unit = ReservationUnit::factory()->for($reservation)->create([
        'property_id' => $property->id,
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-23',
        'adults' => 2,
        'children' => 1,
        'status' => UnitStatus::Confirmed,
    ]);

    $shared = ChargeItem::factory()->for($property)->create(['name' => 'Airport van', 'default_amount' => '40.00', 'charging_unit' => ChargingUnit::PerGuest]);
    $private = ChargeItem::factory()->for($property)->create(['name' => 'Private car', 'default_amount' => '150.00', 'charging_unit' => ChargingUnit::PerStay]);

    return [
        'owner' => $owner,
        'property' => $property,
        'reservation' => $reservation,
        'unit' => $unit,
        'in' => TransportRoute::factory()->for($property)->oneWay(TransportDirection::In)->create(['name' => 'Airport to hotel', 'per_person_charge_item_id' => $shared->id, 'private_charge_item_id' => $private->id]),
        'out' => TransportRoute::factory()->for($property)->oneWay(TransportDirection::Out)->create(['name' => 'Hotel to airport']),
        'shared' => $shared,
        'private' => $private,
    ];
}

/**
 * The set route of one unit and direction.
 *
 * @param  array<string, mixed>  $fixture
 */
function transferSetUrl(array $fixture, ReservationUnit $unit, string $direction): string
{
    return route('reservations.units.transfers.set', ['property' => $fixture['property']->code, 'reservation' => $unit->reservation_id, 'unit' => $unit->id, 'direction' => $direction]);
}

/** Put a transfer on the van run of this vehicle and driver, as the run sheet does. */
function putOnVanRun(UnitTransfer $transfer, ?int $vehicleId, ?int $driverId): UnitTransfer
{
    app(PlaceTransferOnRun::class)($transfer, $vehicleId, $driverId);

    return $transfer->refresh();
}

/**
 * The vehicle and driver (in charge) of a transfer's van run.
 *
 * @return array{0: int|null, 1: int|null}
 */
function vanRunPicks(UnitTransfer $transfer): array
{
    $run = $transfer->fresh()?->transportRun;

    return [$run?->vehicle_id, $run?->crew->first(fn ($member): bool => (bool) $member->pivot->in_charge)?->id];
}

/**
 * A fare of the property: an available Transport charge item with a fixed price, charged per guest unless said otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function transportFare(Property $property, ChargingUnit $unit = ChargingUnit::PerGuest, array $attributes = []): ChargeItem
{
    $fare = ChargeItem::factory()->for($property)->create(['default_amount' => '30.00', 'charging_unit' => $unit, ...$attributes]);
    $fare->transactionCode->update(['category' => TransactionCategory::Transport]);

    return $fare->refresh();
}
