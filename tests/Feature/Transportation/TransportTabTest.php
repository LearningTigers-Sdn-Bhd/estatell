<?php

use App\Actions\Reservations\AddUnitAddOn;
use App\Actions\Transportation\SetTransportLeg;
use App\Data\Reservations\NewAddOnData;
use App\Enums\ChargingUnit;
use App\Enums\TransactionCategory;
use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Features\Transportation;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\RatePlanInclusion;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLeg;
use App\Models\UnitTransportLegAddOn;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/BoatSailingHelpers.php';

/** A Transport fare of the property: per guest by default, once per trip with `PerItem`. */
function tabFare(Property $property, string $name, string $amount, ChargingUnit $unit = ChargingUnit::PerGuest): ChargeItem
{
    $item = ChargeItem::factory()->for($property)->create(['name' => $name, 'default_amount' => $amount, 'charging_unit' => $unit, 'active' => true]);
    $item->transactionCode->update(['category' => TransactionCategory::Transport]);

    return $item->refresh();
}

/**
 * A property with boats and land transfers: the sailing setup, a road route with a shared fare, and a confirmed unit.
 *
 * @return array<string, mixed>
 */
function tabSetup(): array
{
    $setup = sailingSetup();
    Feature::for($setup['property'])->activate(Transportation::class, ['boat', 'road']);
    $shared = tabFare($setup['property'], 'Airport van', '40.00');
    $road = TransportRoute::factory()->road()->for($setup['property'])->create(['name' => 'Airport to jetty', 'per_person_charge_item_id' => $shared->id]);

    return $setup + ['road' => $road, 'shared' => $shared, 'unit' => sailingUnit($setup['property'])];
}

test('the Transport tab lists each room\'s legs in travel order, in by road then boat and out by boat then road', function () {
    $setup = tabSetup();
    $set = app(SetTransportLeg::class);
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['road']->id, '07:30', 'AK 6231', bags: 2));
    $set($setup['owner'], $setup['unit'], boatLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['departure']->id));

    $this->actingAs($setup['owner'])
        ->get(route('reservations.transport', [$setup['property']->code, $setup['unit']->reservation_id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tab', 'transport')
            ->has('legRows', 4)
            ->where('legRows.0.mode', 'road')
            ->where('legRows.0.direction', 'in')
            ->where('legRows.0.time', '07:30')
            ->where('legRows.0.bags', 2)
            ->where('legRows.0.price', 'Airport van · 40.00')
            ->where('legRows.1.mode', 'boat')
            ->where('legRows.1.chargeTypeLabel', 'Scheduled boat')
            ->where('legRows.1.departureLabel', '09:00 → 09:45')
            ->where('legRows.1.time', '09:45')
            ->where('legRows.1.run', 'MV Sand Bay 1')
            ->where('legRows.2.mode', 'boat')
            ->where('legRows.2.direction', 'out')
            ->where('legRows.2.chargeType', null)
            ->where('legRows.3.mode', 'road')
            ->where('legRows.3.direction', 'out')
            ->has('transportRoutes', 2)
            ->has('chargeTypes.boat', 3)
            ->has('chargeTypes.road', 3)
            ->has('boatSetup', 1));

    $this->get(route('reservations.show', [$setup['property']->code, $setup['unit']->reservation_id]))
        ->assertInertia(fn ($page) => $page->where('unit.transferIn', '07:30 Shared')->where('unit.transferOut', null));
});

test('a leg is set and cleared through the one leg route, and logs the transport leg events', function () {
    $setup = tabSetup();
    $params = ['property' => $setup['property']->code, 'reservation' => $setup['unit']->reservation_id, 'unit' => $setup['unit']->id, 'mode' => 'road', 'direction' => 'out'];

    $this->actingAs($setup['owner'])
        ->put(route('reservations.units.transport.set', $params), ['charge_type' => 'per_person', 'transport_route_id' => $setup['road']->id, 'time' => '12:00'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Transfer out saved.']);

    $leg = UnitTransportLeg::query()->sole();

    expect($leg->direction)->toBe(TransportDirection::Out)
        ->and($leg->pickup_time)->toBe('12:00:00')
        ->and(Activity::query()->where('event', 'reservation.transport_leg_set')->sole()->description)->toBe('Transfer out: Shared, Airport to jetty at 12:00.');

    $this->delete(route('reservations.units.transport.clear', $params))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Transfer out removed.']);

    expect(UnitTransportLeg::query()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'reservation.transport_leg_cleared')->exists())->toBeTrue();
});

test('a charter with several boat routes serving its direction needs a route, and then takes that route\'s charter price', function () {
    $setup = tabSetup();
    $charter = tabFare($setup['property'], 'Charter boat', '280.00', ChargingUnit::PerItem);
    $route = $setup['departure']->route;
    $route->update(['private_charge_item_id' => $charter->id]);
    $second = TransportRoute::factory()->for($setup['property'])->create(['name' => 'Second jetty']);
    TransportDeparture::factory()->for($setup['property'])->create(['transport_route_id' => $second->id, 'leaves_at' => '13:00', 'arrives_at' => '13:45']);
    $set = app(SetTransportLeg::class);

    expect($set($setup['owner'], $setup['unit'], boatLeg(TransportDirection::In, TransportChargeType::Private, time: '10:30'))->refusal)->toBe('route_not_found')
        ->and(UnitTransportLeg::query()->exists())->toBeFalse();

    expect($set($setup['owner'], $setup['unit'], boatLeg(TransportDirection::In, TransportChargeType::Private, time: '10:30', routeId: $route->id))->isRefused())->toBeFalse();

    $addOn = UnitAddOn::query()->sole();

    expect(UnitTransportLeg::query()->sole()->transport_route_id)->toBe($route->id)
        ->and($addOn->charge_item_id)->toBe($charter->id)
        ->and($addOn->quantity)->toBe(1)
        ->and($setup['unit']->refresh()->arrival_time)->toBe('10:30:00');
});

test('one charge sync skips a fare the rate plan includes or the room already has, for boat and road alike', function () {
    $setup = tabSetup();
    $charter = tabFare($setup['property'], 'Charter boat', '280.00', ChargingUnit::PerItem);
    $setup['departure']->route->update(['private_charge_item_id' => $charter->id]);
    RatePlanInclusion::factory()->create(['rate_plan_id' => $setup['unit']->rate_plan_id, 'charge_item_id' => $charter->id, 'position' => 0]);
    app(AddUnitAddOn::class)($setup['owner'], $setup['unit'], new NewAddOnData(chargeItemId: $setup['shared']->id));
    $set = app(SetTransportLeg::class);

    $set($setup['owner'], $setup['unit'], boatLeg(TransportDirection::In, TransportChargeType::Private, time: '10:30'));
    $set($setup['owner'], $setup['unit'], roadLeg(TransportDirection::In, TransportChargeType::PerPerson, $setup['road']->id, '07:30'));

    expect(UnitTransportLeg::query()->count())->toBe(2)
        ->and(UnitTransportLegAddOn::query()->count())->toBe(0)
        ->and(UnitAddOn::query()->where('charge_item_id', $setup['shared']->id)->count())->toBe(1)
        ->and(UnitAddOn::query()->where('charge_item_id', $charter->id)->exists())->toBeFalse();
});

test('Set transport keeps a road leg\'s note', function () {
    $setup = tabSetup();

    $this->actingAs($setup['owner'])
        ->put(route('reservations.transport.set-many', [$setup['property']->code, $setup['unit']->reservation_id]), ['units' => [[
            'unit_id' => $setup['unit']->id,
            'transfer_in' => ['mode' => 'per_person', 'transfer_route_id' => $setup['road']->id, 'pickup_time' => '07:30', 'note' => 'Meet at gate 3'],
        ]]])
        ->assertSessionHasNoErrors();

    expect(UnitTransportLeg::query()->sole()->note)->toBe('Meet at gate 3');
});
