<?php

use App\Data\Transportation\TransportRouteData;
use App\Enums\ChargingUnit;
use App\Enums\ReservationStatus;
use App\Enums\TransactionCategory;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\ChargeItem;
use App\Models\TransportDeparture;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Models\UnitTransportLeg;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TransferHelpers.php';

test('a road route is added two-way with its prices and vehicle, and the toast names it', function () {
    $fixture = transferFixture();
    $van = TransportVehicle::factory()->road()->for($fixture['property'])->create();
    $shared = transportFare($fixture['property']);

    $this->actingAs($fixture['owner'])
        ->post(route('settings.transportation.routes.store', $fixture['property']->code), [
            'name' => 'Sandakan jetty and hotel',
            'place' => 'Sandakan jetty',
            'minutes' => 25,
            'seats' => 10,
            'per_person_charge_item_id' => $shared->id,
            'private_charge_item_id' => '',
            'default_vehicle_id' => $van->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Sandakan jetty and hotel added.']);

    $route = TransportRoute::query()->where('name', 'Sandakan jetty and hotel')->sole();

    expect($route->property_id)->toBe($fixture['property']->id)
        ->and($route->mode)->toBe(TransportMode::Road)
        ->and($route->direction)->toBeNull()
        ->and($route->minutes)->toBe(25)
        ->and($route->seats)->toBe(10)
        ->and($route->per_person_charge_item_id)->toBe($shared->id)
        ->and($route->private_charge_item_id)->toBeNull()
        ->and($route->default_vehicle_id)->toBe($van->id)
        ->and($route->active)->toBeTrue()
        ->and(Activity::query()->where('event', 'transport_route.created')->count())->toBe(1);
});

test('a route refuses a taken name, a price that is not one of its fares and a vehicle of the other mode', function () {
    $fixture = transferFixture();
    Feature::for($fixture['property'])->activate(Transportation::class, ['boat', 'road']);
    $foreign = ChargeItem::factory()->create(['default_amount' => '10.00']);
    $boat = TransportVehicle::factory()->boat()->for($fixture['property'])->create();

    $this->actingAs($fixture['owner'])
        ->post(route('settings.transportation.routes.store', $fixture['property']->code), [
            'mode' => 'road',
            'name' => 'AIRPORT TO HOTEL',
            'place' => 'Airport',
            'per_person_charge_item_id' => $foreign->id,
            'default_vehicle_id' => $boat->id,
        ])
        ->assertSessionHasErrors([
            'name' => 'Another route already uses this name.',
            'per_person_charge_item_id' => 'Pick an available fare charged per guest.',
            'default_vehicle_id',
        ]);

    // A boat route may share a road route's name. Its private price is the charter price: a once per trip fare.
    $this->post(route('settings.transportation.routes.store', $fixture['property']->code), [
        'mode' => 'boat',
        'name' => 'Airport to hotel',
        'place' => 'Jetty',
        'private_charge_item_id' => $fixture['private']->id,
    ])->assertSessionHasErrors(['private_charge_item_id' => 'Pick an available fare charged once per trip.']);

    $charter = ChargeItem::factory()->for($fixture['property'])->create(['charging_unit' => ChargingUnit::PerItem, 'name' => 'Charter boat']);
    $charter->transactionCode->update(['category' => TransactionCategory::Transport]);
    $this->post(route('settings.transportation.routes.store', $fixture['property']->code), [
        'mode' => 'boat',
        'name' => 'Airport to hotel',
        'place' => 'Jetty',
        'private_charge_item_id' => $charter->id,
    ])->assertSessionHasNoErrors();

    expect(TransportRoute::query()->ofMode(TransportMode::Boat)->sole()->private_charge_item_id)->toBe($charter->id);
});

test('the Available switch turns a route off, and an edit keeps its mode', function () {
    $fixture = transferFixture();
    $url = route('settings.transportation.routes.update', [$fixture['property']->code, $fixture['in']->id]);
    $row = ['mode' => 'boat', 'name' => 'Airport to hotel', 'place' => 'Sandakan Airport'];

    $this->actingAs($fixture['owner'])->put($url, [...$row, 'active' => false])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Airport to hotel is unavailable.']);
    $this->put($url, [...$row, 'place' => 'SDK Airport'])->assertSessionHasNoErrors();

    $route = $fixture['in']->refresh();

    expect($route->active)->toBeFalse()
        ->and($route->place)->toBe('SDK Airport')
        ->and($route->mode)->toBe(TransportMode::Road)
        ->and(Activity::query()->where('event', 'transport_route.updated')->count())->toBe(2);
});

test('the routes page lists the routes of the property\'s modes and needs the feature, the permission and the property', function () {
    $fixture = transferFixture();
    TransportRoute::factory()->for($fixture['property'])->create(['name' => 'Main jetty']);

    $this->actingAs($fixture['owner'])
        ->get(route('settings.transportation.routes.index', $fixture['property']->code))
        ->assertInertia(fn ($page) => $page->component('settings/transportation/routes')
            ->where('modes', ['road'])
            ->has('routes', 2)
            ->where('routes.0.name', 'Airport to hotel')
            ->where('routes.0.perPersonAmount', $fixture['shared']->default_amount));

    $other = transferFixture();
    $this->put(route('settings.transportation.routes.update', [$fixture['property']->code, $other['in']->id]), ['name' => 'X', 'place' => 'Y'])
        ->assertNotFound();

    $staff = User::factory()->for($fixture['property'])->withPermissions(['reservations.view'])->create();
    $this->actingAs($staff)->get(route('settings.transportation.routes.index', $fixture['property']->code))->assertForbidden();

    $off = transferFixture(featureOn: false);
    $this->actingAs($off['owner'])->get(route('settings.transportation.routes.index', $off['property']->code))->assertNotFound();
});

test('a new route opens on its page, whose Details tab has the route, the routes to switch to and its mode\'s choices', function () {
    $fixture = transferFixture();
    $code = $fixture['property']->code;

    $response = $this->actingAs($fixture['owner'])
        ->post(route('settings.transportation.routes.store', $code), ['name' => 'Jetty and hotel', 'place' => 'Sandakan jetty']);
    $route = TransportRoute::query()->where('name', 'Jetty and hotel')->sole();
    $response->assertRedirect(route('settings.transportation.routes.show', [$code, $route]));

    $this->get(route('settings.transportation.routes.show', [$code, $route]))
        ->assertInertia(fn ($page) => $page->component('settings/transportation/route')
            ->where('route.name', 'Jetty and hotel')
            ->where('modeOption.perPersonLabel', 'Shared')
            ->has('routeSwitch', 3)
            ->has('perPersonFares')
            ->has('privateFares')
            ->has('vehicles'));
});

test('each price picker lists only the fares of its unit, and a route keeps an item it has that is not a fare, with a warning', function () {
    $fixture = transferFixture();
    $property = $fixture['property'];
    $route = $fixture['in'];
    $perGuest = transportFare($property, attributes: ['name' => 'Shared van']);
    $perTrip = transportFare($property, ChargingUnit::PerItem, ['name' => 'Private van']);
    transportFare($property, attributes: ['name' => 'Old van', 'active' => false]);
    transportFare($property, attributes: ['name' => 'Every booking', 'auto_add' => true]);
    transportFare($property, ChargingUnit::PerStay, ['name' => 'Per stay transport']);

    // The fixture's route has "Airport van" (per guest, not Transport) and "Private car" (per stay): neither is a fare,
    // so neither is listed; each stays as the field's value with a warning, on the page and in the Routes list.
    $this->actingAs($fixture['owner'])
        ->get(route('settings.transportation.routes.show', [$property->code, $route]))
        ->assertInertia(fn ($page) => $page
            ->where('perPersonFares', [['value' => (string) $perGuest->id, 'label' => 'Shared van', 'amount' => '30.00']])
            ->where('privateFares', [['value' => (string) $perTrip->id, 'label' => 'Private van', 'amount' => '30.00']])
            ->where('route.perPersonNotFare', "Airport van is not a transport charge, so it isn't a fare. Pick a fare or create one.")
            ->where('route.privateNotFare', "Private car is not a transport charge, so it isn't a fare. Pick a fare or create one.")
            ->has('fareSheet.units', 2));

    $this->get(route('settings.transportation.routes.index', $property->code))
        ->assertInertia(fn ($page) => $page->where('routes.0.privateNotFare', "Private car is not a transport charge, so it isn't a fare. Pick a fare or create one."));

    $url = route('settings.transportation.routes.update', [$property->code, $route]);
    $row = ['name' => $route->name, 'place' => $route->place, 'per_person_charge_item_id' => $fixture['shared']->id, 'private_charge_item_id' => $fixture['private']->id];

    $this->put($url, $row)->assertSessionHasNoErrors();
    $this->put($url, [...$row, 'private_charge_item_id' => $perGuest->id])
        ->assertSessionHasErrors(['private_charge_item_id' => 'Pick an available fare charged once per trip.']);
    $this->put($url, [...$row, 'per_person_charge_item_id' => $perTrip->id])
        ->assertSessionHasErrors(['per_person_charge_item_id' => 'Pick an available fare charged per guest.']);
    $this->put($url, [...$row, 'per_person_charge_item_id' => $perGuest->id, 'private_charge_item_id' => $perTrip->id])->assertSessionHasNoErrors();

    expect($route->refresh()->per_person_charge_item_id)->toBe($perGuest->id)
        ->and($route->private_charge_item_id)->toBe($perTrip->id);

    $this->get(route('settings.transportation.routes.show', [$property->code, $route]))
        ->assertInertia(fn ($page) => $page->where('route.perPersonNotFare', null)->where('route.privateNotFare', null));
});

test('the warning names why a route price is not a fare', function () {
    $fixture = transferFixture();
    $property = $fixture['property'];
    $route = $fixture['in'];
    $warning = fn (): ?string => TransportRouteData::fromModel($route->refresh()->load(['perPersonChargeItem.transactionCode', 'privateChargeItem.transactionCode']))->privateNotFare;

    $route->update(['private_charge_item_id' => transportFare($property, ChargingUnit::PerStay, ['name' => 'Airport transfer'])->id]);
    expect($warning())->toBe("Airport transfer is charged per stay, so it isn't a fare. Pick a fare or create one.");

    $route->update(['private_charge_item_id' => transportFare($property, ChargingUnit::PerItem, ['name' => 'Old van', 'active' => false])->id]);
    expect($warning())->toBe("Old van is unavailable, so it isn't a fare. Pick a fare or create one.");

    $route->update(['private_charge_item_id' => transportFare($property, ChargingUnit::PerItem, ['name' => 'Van', 'default_amount' => null])->id]);
    expect($warning())->toBe("Van has no fixed price, so it isn't a fare. Pick a fare or create one.");
});

test('a fare added from a route page returns to that page with the new fare to pick', function () {
    $fixture = transferFixture();
    $code = $fixture['property']->code;
    $routePage = route('settings.transportation.routes.show', [$code, $fixture['in']]);

    $this->actingAs($fixture['owner'])
        ->from($routePage)
        ->post(route('settings.transportation.fares.store', $code), [
            'name' => 'Airport to hotel · Private vehicle',
            'code' => 'AIRPORT_PRIVATE',
            'charging_unit' => 'per_item',
            'default_amount' => '150.00',
            'allow_override' => true,
            'tax_ids' => [],
        ])
        ->assertRedirect($routePage)
        ->assertInertiaFlash('fareAdded', ChargeItem::query()->where('name', 'Airport to hotel · Private vehicle')->sole()->id);

    $this->get($routePage)->assertInertia(fn ($page) => $page->where('privateFares.0.label', 'Airport to hotel · Private vehicle'));
});

test('a route page is a 404 for another property\'s route and for a mode the property does not use', function () {
    $fixture = transferFixture();
    $code = $fixture['property']->code;
    $other = transferFixture();
    $boat = TransportRoute::factory()->for($fixture['property'])->create();

    $this->actingAs($fixture['owner'])->get(route('settings.transportation.routes.show', [$code, $other['in']]))->assertNotFound();
    $this->get(route('settings.transportation.routes.show', [$code, $boat]))->assertNotFound();
});

test('a road route with a trip on an open booking cannot be deleted until the booking closes, then past trips keep its name', function () {
    $fixture = transferFixture();
    $code = $fixture['property']->code;
    $leg = UnitTransportLeg::factory()->road()->for($fixture['unit'], 'reservationUnit')->create(['property_id' => $fixture['property']->id, 'transport_route_id' => $fixture['in']->id]);

    $this->actingAs($fixture['owner'])
        ->get(route('settings.transportation.routes.index', $code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('routes.0.name', 'Airport to hotel')
            ->where('routes.0.openBookings', 1)
            ->where('routes.0.activeDepartures', 0));

    $this->delete(route('settings.transportation.routes.destroy', [$code, $fixture['in']]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'An open booking has a trip on Airport to hotel. Move or remove that trip first.']);
    expect($fixture['in']->fresh()->trashed())->toBeFalse()
        ->and(Activity::query()->where('event', 'transport_route.deleted')->exists())->toBeFalse();

    $fixture['reservation']->forceFill(['status' => ReservationStatus::Completed])->save();

    $this->delete(route('settings.transportation.routes.destroy', [$code, $fixture['in']]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Airport to hotel deleted.']);

    $route = TransportRoute::withTrashed()->findOrFail($fixture['in']->id);
    expect($route->trashed())->toBeTrue()
        ->and($route->active)->toBeFalse()
        ->and($leg->fresh()->transportRoute->name)->toBe('Airport to hotel')
        ->and(Activity::query()->where('event', 'transport_route.deleted')->sole()->properties['name'])->toBe('Airport to hotel');

    $this->get(route('settings.transportation.routes.index', $code))->assertInertia(fn (Assert $page) => $page->has('routes', 1));
    $this->get(route('settings.transportation.routes.show', [$code, $route]))->assertNotFound();

    // The name is free again.
    $this->post(route('settings.transportation.routes.store', $code), ['name' => 'Airport to hotel', 'place' => 'Airport'])
        ->assertSessionHasNoErrors();
});

test('a boat route is deleted once its departures are off and no open booking sails on them, and its departures leave Boat schedules', function () {
    $fixture = transferFixture();
    $code = $fixture['property']->code;
    Feature::for($fixture['property'])->activate(Transportation::class, ['boat', 'road']);
    $departure = TransportDeparture::factory()->for($fixture['property'])->create(['pickup_point' => 'Kuala Besut jetty']);
    $route = $departure->route;
    UnitTransportLeg::factory()->for($fixture['unit'], 'reservationUnit')->create(['property_id' => $fixture['property']->id, 'transport_departure_id' => $departure->id]);

    $this->actingAs($fixture['owner'])
        ->delete(route('settings.transportation.routes.destroy', [$code, $route]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Kuala Besut jetty has departures that are on. Turn them off first.']);

    $departure->update(['active' => false]);
    $this->get(route('settings.transportation.routes.index', $code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('routes.0.name', 'Kuala Besut jetty')
            ->where('routes.0.activeDepartures', 0)
            ->where('routes.0.openBookings', 1));
    $this->delete(route('settings.transportation.routes.destroy', [$code, $route]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'An open booking has a trip on Kuala Besut jetty. Move or remove that trip first.']);

    $fixture['reservation']->forceFill(['status' => ReservationStatus::Cancelled])->save();
    $this->delete(route('settings.transportation.routes.destroy', [$code, $route]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kuala Besut jetty deleted.']);

    expect($departure->fresh()->route->name)->toBe('Kuala Besut jetty');
    $this->get(route('settings.transportation.boat-schedules.index', $code))
        ->assertInertia(fn (Assert $page) => $page->has('routes', 0)->has('departures', 0));
});

test('deleting a route needs the settings permission and the property', function () {
    $fixture = transferFixture();
    $frontDesk = User::factory()->for($fixture['property'])->withPermissions(['front-desk.view'])->create();
    $other = transferFixture();

    $this->actingAs($frontDesk)->delete(route('settings.transportation.routes.destroy', [$fixture['property']->code, $fixture['out']]))->assertForbidden();
    $this->actingAs($fixture['owner'])->delete(route('settings.transportation.routes.destroy', [$fixture['property']->code, $other['out']]))->assertNotFound();

    expect(TransportRoute::query()->count())->toBe(4);
});
