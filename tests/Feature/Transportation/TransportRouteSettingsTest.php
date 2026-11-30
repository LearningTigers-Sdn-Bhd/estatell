<?php

use App\Enums\ChargingUnit;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\ChargeItem;
use App\Models\TransportRoute;
use App\Models\TransportVehicle;
use App\Models\User;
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

    // A boat route may share a road route's name, and takes no private price until step 11.
    $this->post(route('settings.transportation.routes.store', $fixture['property']->code), [
        'mode' => 'boat',
        'name' => 'Airport to hotel',
        'place' => 'Jetty',
        'private_charge_item_id' => $fixture['private']->id,
    ])->assertSessionHasNoErrors();

    expect(TransportRoute::query()->ofMode(TransportMode::Boat)->sole()->private_charge_item_id)->toBeNull();
});

test('the Available switch turns a route off, and an edit keeps its mode and direction', function () {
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
        ->and($route->direction?->value)->toBe('in')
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
            ->where('routes.0.directionLabel', 'Transfer in')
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
            ->where('route.directionLabel', null)
            ->where('modeOption.perPersonLabel', 'Shared')
            ->has('routeSwitch', 3)
            ->has('perPersonFares')
            ->has('privateFares')
            ->has('vehicles'));
});

test('each price picker lists only the fares of its unit, and a route keeps an item it has that is not a fare', function () {
    $fixture = transferFixture();
    $property = $fixture['property'];
    $route = $fixture['in'];
    $perGuest = transportFare($property, attributes: ['name' => 'Shared van']);
    $perTrip = transportFare($property, ChargingUnit::PerItem, ['name' => 'Private van']);
    transportFare($property, attributes: ['name' => 'Old van', 'active' => false]);
    transportFare($property, attributes: ['name' => 'Every booking', 'auto_add' => true]);
    transportFare($property, ChargingUnit::PerStay, ['name' => 'Per stay transport']);

    // The fixture's route has "Airport van" (per guest, not Transport) and "Private car" (per stay): neither is a fare.
    $this->actingAs($fixture['owner'])
        ->get(route('settings.transportation.routes.show', [$property->code, $route]))
        ->assertInertia(fn ($page) => $page
            ->where('perPersonFares', [
                ['value' => (string) $perGuest->id, 'label' => 'Shared van'],
                ['value' => (string) $fixture['shared']->id, 'label' => 'Airport van (Not a fare)'],
            ])
            ->where('privateFares', [
                ['value' => (string) $perTrip->id, 'label' => 'Private van'],
                ['value' => (string) $fixture['private']->id, 'label' => 'Private car (Not a fare)'],
            ]));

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
});

test('a route page is a 404 for another property\'s route and for a mode the property does not use', function () {
    $fixture = transferFixture();
    $code = $fixture['property']->code;
    $other = transferFixture();
    $boat = TransportRoute::factory()->for($fixture['property'])->create();

    $this->actingAs($fixture['owner'])->get(route('settings.transportation.routes.show', [$code, $other['in']]))->assertNotFound();
    $this->get(route('settings.transportation.routes.show', [$code, $boat]))->assertNotFound();
});
