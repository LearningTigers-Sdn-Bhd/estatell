<?php

use App\Actions\Transportation\SetTransportLeg;
use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Enums\UnitStatus;
use App\Features\Transportation;
use App\Models\BusinessDate;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransportCrewMember;
use App\Models\TransportDeparture;
use App\Models\TransportVehicle;
use App\Models\UnitTransportLeg;
use App\Models\User;
use App\Services\Boats\DateSailing;
use App\Services\Boats\DateSailings;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;

require_once __DIR__.'/TransportLegHelpers.php';

/**
 * An owner, a property with the Boats feature on and a business date of 10 Oct 2026, a Boat in departure at 09:00 (arrives
 * 09:45) with MV Sand Bay 1 (12 seats) and the crew Din (in charge) and Razak, and a second Boat in departure at 11:00.
 *
 * @return array{owner: User, property: Property, departure: TransportDeparture, other: TransportDeparture, boat: TransportVehicle, spare: TransportVehicle, din: TransportCrewMember, razak: TransportCrewMember, date: CarbonImmutable}
 */
function sailingSetup(): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-10']);
    Feature::for($property)->activate(Transportation::class, ['boat']);

    $boat = TransportVehicle::factory()->boat()->for($property)->create(['name' => 'MV Sand Bay 1', 'seats' => 12]);
    $spare = TransportVehicle::factory()->boat()->for($property)->create(['name' => 'MV Sand Bay 2', 'seats' => 8]);
    $din = TransportCrewMember::factory()->for($property)->create(['name' => 'Din']);
    $razak = TransportCrewMember::factory()->for($property)->create(['name' => 'Razak']);
    $departure = TransportDeparture::factory()->for($property)->create(['direction' => TransportDirection::In, 'leaves_at' => '09:00', 'arrives_at' => '09:45', 'pickup_point' => 'Kuala Besut jetty', 'seats' => 20, 'default_vehicle_id' => $boat->id]);
    $departure->crew()->attach($din->id, ['in_charge' => true]);
    $departure->crew()->attach($razak->id, ['in_charge' => false]);
    $other = TransportDeparture::factory()->for($property)->create(['direction' => TransportDirection::In, 'leaves_at' => '11:00', 'arrives_at' => '11:45', 'pickup_point' => 'Kuala Besut jetty', 'seats' => 20]);

    return compact('owner', 'property', 'departure', 'other', 'boat', 'spare', 'din', 'razak') + ['date' => CarbonImmutable::parse('2026-10-20')];
}

/** A Confirmed unit arriving 20 Oct and leaving 23 Oct, with 2 adults, at 15:00 in and 11:00 out. */
function sailingUnit(Property $property, array $attributes = []): ReservationUnit
{
    $reservation = Reservation::factory()->create(['property_id' => $property->id]);

    return ReservationUnit::factory()->for($reservation)->create([
        'property_id' => $property->id,
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-23',
        'arrival_time' => '15:00:00',
        'departure_time' => '11:00:00',
        'adults' => 2,
        'children' => 0,
        'status' => UnitStatus::Confirmed,
        ...$attributes,
    ]);
}

function sailingFare(Property $property, string $amount): ChargeItem
{
    $item = ChargeItem::factory()->for($property)->create(['default_amount' => $amount, 'charging_unit' => ChargingUnit::PerGuest, 'active' => true]);
    $item->transactionCode->update(['category' => TransactionCategory::Transport]);

    return $item->refresh();
}

/** A unit with a Boat in trip on the departure, set through SetBoatTrip so the fare rows exist. */
function sailingTrip(array $setup, TransportDeparture $departure, array $unit = []): UnitTransportLeg
{
    $unit = sailingUnit($setup['property'], $unit);
    $result = app(SetTransportLeg::class)($setup['owner'], $unit, boatLeg(TransportDirection::In, TransportChargeType::PerPerson, $departure->id));
    expect($result->isRefused())->toBeFalse();

    return UnitTransportLeg::query()->ofMode(TransportMode::Boat)->where('reservation_unit_id', $unit->id)->sole();
}

function sailingMain(array $setup): DateSailing
{
    return app(DateSailings::class)->forDate($setup['property'], $setup['date'], [$setup['departure']->id])[$setup['departure']->id][0];
}
