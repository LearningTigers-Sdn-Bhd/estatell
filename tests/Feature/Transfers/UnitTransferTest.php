<?php

use App\Enums\TransportChargeType;
use App\Enums\TransportMode;
use App\Enums\UnitStatus;
use App\Models\FolioLine;
use App\Models\RatePlanInclusion;
use App\Models\ReservationUnit;
use App\Models\TransportCrewMember;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Models\UnitAddOn;
use App\Models\UnitTransportLeg;
use App\Models\UnitTransportLegAddOn;
use App\Models\User;
use App\Services\Reservations\AddOnLabel;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TransferHelpers.php';

/** @param  array<string, mixed>  $fixture */
function transferBody(array $fixture, string $mode = 'per_person', array $overrides = []): array
{
    return ['charge_type' => $mode, 'transport_route_id' => $fixture['in']->id, 'time' => '10:30', 'flight_number' => 'ak 6231', ...$overrides];
}

test('a shared transfer in charges the route\'s per-guest price and records the flight number', function () {
    $fixture = transferFixture();

    $this->actingAs($fixture['owner'])
        ->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Transfer in saved.']);

    $transfer = UnitTransportLeg::query()->ofMode(TransportMode::Road)->sole();
    $addOn = UnitAddOn::query()->where('reservation_unit_id', $fixture['unit']->id)->sole();

    expect($transfer->charge_type)->toBe(TransportChargeType::PerPerson)
        ->and($transfer->pickup_time)->toBe('10:30:00')
        ->and($transfer->flight_number)->toBe('AK 6231')
        ->and($addOn->charge_item_id)->toBe($fixture['shared']->id)
        ->and($addOn->quantity)->toBe(3)
        ->and(UnitTransportLegAddOn::query()->where('unit_transport_leg_id', $transfer->id)->count())->toBe(1)
        ->and(Activity::query()->where('event', 'reservation.transport_leg_set')->sole()->description)->toBe('Transfer in: Shared, Airport to hotel at 10:30.');
});

test('a transfer charge names its leg on the folio as a transfer, not a boat', function () {
    $fixture = transferFixture();

    $this->actingAs($fixture['owner'])->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture))->assertSessionHasNoErrors();

    $addOn = UnitAddOn::query()->with(['chargeItem', 'ageGroup', 'legLinks.unitTransportLeg'])->sole();

    expect(AddOnLabel::for($addOn))->toBe('Airport van · Transfer in');
});

test('switching to private replaces the unposted shared charge, and in package removes it', function () {
    $fixture = transferFixture();
    $this->actingAs($fixture['owner'])->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture));

    $this->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, 'private'))->assertSessionHasNoErrors();

    $addOn = UnitAddOn::query()->where('reservation_unit_id', $fixture['unit']->id)->sole();
    expect($addOn->charge_item_id)->toBe($fixture['private']->id)
        ->and($addOn->quantity)->toBe(1);

    $this->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, 'included'))->assertSessionHasNoErrors();

    expect(UnitAddOn::query()->count())->toBe(0)
        ->and(UnitTransportLeg::query()->ofMode(TransportMode::Road)->sole()->charge_type)->toBe(TransportChargeType::Included);
});

test('a new pick-up time keeps the charge, and a set that changes nothing logs nothing', function () {
    $fixture = transferFixture();
    $this->actingAs($fixture['owner'])->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture));
    $addOnId = UnitAddOn::query()->sole()->id;

    $this->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, overrides: ['time' => '11:15']));
    $this->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, overrides: ['time' => '11:15']));

    expect(UnitAddOn::query()->sole()->id)->toBe($addOnId)
        ->and(UnitTransportLeg::query()->ofMode(TransportMode::Road)->sole()->pickup_time)->toBe('11:15:00')
        ->and(Activity::query()->where('event', 'reservation.transport_leg_set')->count())->toBe(2);
});

test('a package that includes the transfer item is not charged again', function () {
    $fixture = transferFixture();
    RatePlanInclusion::factory()->create(['rate_plan_id' => $fixture['unit']->rate_plan_id, 'charge_item_id' => $fixture['shared']->id]);

    $this->actingAs($fixture['owner'])->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture))->assertSessionHasNoErrors();

    expect(UnitTransportLeg::query()->ofMode(TransportMode::Road)->count())->toBe(1)
        ->and(UnitAddOn::query()->count())->toBe(0);
});

test('a posted charge is kept on change, and the toast says to reverse it', function () {
    $fixture = transferFixture();
    $this->actingAs($fixture['owner'])->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture));
    UnitAddOn::query()->sole()->forceFill(['folio_line_id' => FolioLine::factory()->create()->id])->save();

    $this->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, 'private'))
        ->assertInertiaFlash('toast', ['type' => 'warning', 'message' => 'Transfer in saved. The old charge is already posted. Reverse it on the folio if needed.']);

    expect(UnitAddOn::query()->where('reservation_unit_id', $fixture['unit']->id)->count())->toBe(2);
});

test('a boat route, a route of another property or one turned off is refused and nothing is saved', function (Closure $route) {
    $fixture = transferFixture();

    $this->actingAs($fixture['owner'])
        ->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, overrides: ['transport_route_id' => $route($fixture)->id]))
        ->assertSessionHasErrors(['transport_route_id' => 'Pick an available route.']);

    expect(UnitTransportLeg::query()->ofMode(TransportMode::Road)->count())->toBe(0)
        ->and(UnitAddOn::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'reservation.transport_leg_set')->count())->toBe(0);
})->with([
    'a boat route' => [fn (array $fixture) => TransportRoute::factory()->for($fixture['property'])->create()],
    'another property' => [fn (array $fixture) => TransportRoute::factory()->road()->create()],
    'turned off' => [fn (array $fixture) => TransportRoute::factory()->for($fixture['property'])->road()->create(['active' => false])],
]);

test('a transfer in cannot change once the room is checked in, but a transfer out can', function () {
    $fixture = transferFixture();
    $fixture['unit']->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();

    $this->actingAs($fixture['owner'])
        ->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture))
        ->assertSessionHasErrors(['form' => 'This room can no longer change this transfer.']);

    $this->put(transferSetUrl($fixture, $fixture['unit'], 'out'), transferBody($fixture, 'included', ['transport_route_id' => $fixture['out']->id]))
        ->assertSessionHasNoErrors();

    expect(UnitTransportLeg::query()->ofMode(TransportMode::Road)->sole()->direction->value)->toBe('out');
});

test('the request checks the time and the flight number', function () {
    $fixture = transferFixture();

    $this->actingAs($fixture['owner'])
        ->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, overrides: ['time' => 'noon', 'flight_number' => 'AK-6231!']))
        ->assertSessionHasErrors(['time', 'flight_number' => 'Use letters and numbers only, such as AK 6231.']);
});

test('clearing a transfer removes it and its unposted charge', function () {
    $fixture = transferFixture();
    $this->actingAs($fixture['owner'])->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture));

    $this->delete(route('reservations.units.transport.clear', ['mode' => 'road', 'property' => $fixture['property']->code, 'reservation' => $fixture['reservation']->id, 'unit' => $fixture['unit']->id, 'direction' => 'in']))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Transfer in removed.']);

    expect(UnitTransportLeg::query()->ofMode(TransportMode::Road)->count())->toBe(0)
        ->and(UnitAddOn::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'reservation.transport_leg_cleared')->count())->toBe(1);
});

test('the routes need the feature, the manage permission and the property', function () {
    $off = transferFixture(featureOn: false);
    $this->actingAs($off['owner'])->put(transferSetUrl($off, $off['unit'], 'in'), transferBody($off))->assertNotFound();
    $this->get(route('reservations.transport', [$off['property']->code, $off['reservation']->id]))->assertNotFound();
    $this->get(route('reservations.transfers', [$off['property']->code, $off['reservation']->id]))->assertRedirect(route('reservations.transport', [$off['property']->code, $off['reservation']->id]));

    $fixture = transferFixture();
    $viewer = User::factory()->for($fixture['property'])->withPermissions(['reservations.view'])->create();
    $this->actingAs($viewer)->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture))->assertForbidden();

    $other = transferFixture();
    $this->actingAs($fixture['owner'])
        ->put(route('reservations.units.transport.set', ['mode' => 'road', 'property' => $fixture['property']->code, 'reservation' => $other['reservation']->id, 'unit' => $other['unit']->id, 'direction' => 'in']), transferBody($fixture))
        ->assertNotFound();
});

test('the Transport tab lists both directions of each room, with the set transfer, its price and the routes', function () {
    $fixture = transferFixture();
    putOnVanRun(UnitTransportLeg::factory()->road()->create([
        'property_id' => $fixture['property']->id,
        'reservation_unit_id' => $fixture['unit']->id,
        'transport_route_id' => $fixture['in']->id,
        'flight_number' => 'AK 6231',
    ]), null, TransportCrewMember::factory()->driver()->for($fixture['property'])->create(['name' => 'Ah Seng', 'works_for' => 'Kina Tours'])->id);

    $this->actingAs($fixture['owner'])
        ->get(route('reservations.transport', [$fixture['property']->code, $fixture['reservation']->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reservations/show')
            ->where('tab', 'transport')
            ->where('hasTransport', true)
            ->has('legRows', 2)
            ->where('legRows.0.mode', 'road')
            ->where('legRows.0.direction', 'in')
            ->where('legRows.0.chargeType', 'per_person')
            ->where('legRows.0.chargeTypeLabel', 'Shared')
            ->where('legRows.0.flightNumber', 'AK 6231')
            ->where('legRows.0.run', 'Ah Seng (Kina Tours)')
            ->where('legRows.0.price', $fixture['shared']->name.' · '.$fixture['shared']->default_amount)
            ->where('legRows.0.canEdit', true)
            ->where('legRows.1.direction', 'out')
            ->where('legRows.1.chargeType', null)
            ->has('transportRoutes', 2)
            ->has('chargeTypes.road', 3)
            ->missing('chargeTypes.boat'));
});

test('the run sheet lists the transfers of a date by pick-up time, and staff assign a vehicle and a driver', function () {
    $fixture = transferFixture();
    $in = UnitTransportLeg::factory()->road()->create(['property_id' => $fixture['property']->id, 'reservation_unit_id' => $fixture['unit']->id, 'transport_route_id' => $fixture['in']->id, 'pickup_time' => '14:00']);
    $earlier = transferFixture();
    $otherUnit = ReservationUnit::factory()->for($fixture['reservation'])->create(['property_id' => $fixture['property']->id, 'arrival_date' => '2026-10-18', 'departure_date' => '2026-10-20', 'adults' => 4, 'children' => 0, 'status' => UnitStatus::Confirmed]);
    UnitTransportLeg::factory()->road()->create(['property_id' => $fixture['property']->id, 'reservation_unit_id' => $otherUnit->id, 'direction' => 'out', 'charge_type' => 'private', 'transport_route_id' => $fixture['out']->id, 'pickup_time' => '09:00']);
    UnitTransportLeg::factory()->road()->create(['property_id' => $earlier['property']->id, 'reservation_unit_id' => $earlier['unit']->id, 'transport_route_id' => $earlier['in']->id]);
    $vehicle = TransportVehicle::factory()->road()->for($fixture['property'])->create();
    $driver = TransportCrewMember::factory()->driver()->for($fixture['property'])->create();

    $this->actingAs($fixture['owner'])
        ->get(route('transfers.index', [$fixture['property']->code, 'date' => '2026-10-20']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('transfers/index')
            ->has('rows', 2)
            ->where('rows.0.pickupTime', '09:00')
            ->where('rows.0.direction', 'out')
            ->where('rows.0.pax', 4)
            ->where('rows.1.id', $in->id)
            ->where('rows.1.pax', 3)
            ->where('rows.1.adults', 2)
            ->where('rows.1.children', 1)
            ->where('rows.1.unit', $fixture['unit']->roomType->name)
            ->where('rows.1.ticked', false)
            ->where('rows.1.runId', null)
            ->where('view', 'list')
            ->where('hasRoutes', true)
            ->where('canAssign', true));

    $this->put(route('transfers.assign', [$fixture['property']->code, $in->id]), ['transfer_vehicle_id' => $vehicle->id, 'transfer_driver_id' => $driver->id])
        ->assertRedirect();

    expect(vanRunPicks($in))->toBe([$vehicle->id, $driver->id])
        ->and(Activity::query()->where('event', 'reservation.transfer_assigned')->count())->toBe(1);
});

test('assigning refuses a vehicle of another property and a transfer of another property is a 404', function () {
    $fixture = transferFixture();
    $transfer = UnitTransportLeg::factory()->road()->create(['property_id' => $fixture['property']->id, 'reservation_unit_id' => $fixture['unit']->id, 'transport_route_id' => $fixture['in']->id]);

    $this->actingAs($fixture['owner'])
        ->put(route('transfers.assign', [$fixture['property']->code, $transfer->id]), ['transfer_vehicle_id' => TransportVehicle::factory()->road()->create()->id])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Pick an available vehicle.']);

    expect(vanRunPicks($transfer))->toBe([null, null]);

    $other = transferFixture();
    $otherTransfer = UnitTransportLeg::factory()->road()->create(['property_id' => $other['property']->id, 'reservation_unit_id' => $other['unit']->id, 'transport_route_id' => $other['in']->id]);
    $this->put(route('transfers.assign', [$fixture['property']->code, $otherTransfer->id]), [])->assertNotFound();
});

test('the bags are saved with the transfer, and a change of bags alone is saved and logged', function () {
    $fixture = transferFixture();
    $this->actingAs($fixture['owner']);

    $this->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, overrides: ['bags' => '3']))->assertSessionHasNoErrors();
    $this->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, overrides: ['bags' => '4']))->assertSessionHasNoErrors();
    $this->put(transferSetUrl($fixture, $fixture['unit'], 'in'), transferBody($fixture, overrides: ['bags' => '100']))->assertSessionHasErrors('bags');

    expect(UnitTransportLeg::query()->ofMode(TransportMode::Road)->sole()->bags)->toBe(4)
        ->and(Activity::query()->where('event', 'reservation.transport_leg_set')->count())->toBe(2);
});
