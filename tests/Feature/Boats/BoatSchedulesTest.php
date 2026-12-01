<?php

use App\Enums\DefaultRoleEnum;
use App\Features\Transportation;
use App\Models\PropertySetting;
use App\Models\TransportDeparture;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

test('Boat schedules lists every boat route\'s departures in leave-time order, with the route', function () {
    $owner = User::factory()->owner()->create();
    PropertySetting::factory()->for($owner->property)->create(['currency' => 'MYR']);
    Feature::for($owner->property)->activate(Transportation::class, ['boat', 'road']);
    $labuan = TransportDeparture::factory()->for($owner->property)->create(['pickup_point' => 'Terminal Labuan', 'leaves_at' => '08:00', 'arrives_at' => '09:30']);
    $menumbok = TransportDeparture::factory()->for($owner->property)->out()->create(['pickup_point' => 'Terminal Feri Menumbok', 'leaves_at' => '06:00', 'arrives_at' => '07:00']);
    TransportDeparture::factory()->for(User::factory()->owner()->create()->property)->create();

    $this->actingAs($owner)
        ->get(route('settings.transportation.boat-schedules.index', $owner->property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/transportation/boat-schedules')
            ->where('transportModes', ['boat', 'road'])
            ->has('routes', 2)
            ->has('departures', 2)
            ->where('departures.0.id', $menumbok->id)
            ->where('departures.0.routeId', $menumbok->transport_route_id)
            ->where('departures.0.routeName', 'Terminal Feri Menumbok')
            ->where('departures.1.id', $labuan->id)
            ->where('departures.1.routeName', 'Terminal Labuan'));
});

test('Boat schedules is a 404 while the property does not use boats, and refuses staff without settings access', function () {
    $owner = User::factory()->owner()->create();
    PropertySetting::factory()->for($owner->property)->create(['currency' => 'MYR']);
    $url = route('settings.transportation.boat-schedules.index', $owner->property->code);

    $this->actingAs($owner)->get($url)->assertNotFound();

    Feature::for($owner->property)->activate(Transportation::class, ['road']);
    $this->actingAs($owner)->get($url)->assertNotFound();
    $this->actingAs($owner)
        ->get(route('settings.transportation.routes.index', $owner->property->code))
        ->assertInertia(fn (Assert $page) => $page->where('transportModes', ['road']));

    $frontDesk = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create();
    Feature::for($frontDesk->property)->activate(Transportation::class, ['boat']);

    $this->actingAs($frontDesk)
        ->get(route('settings.transportation.boat-schedules.index', $frontDesk->property->code))
        ->assertForbidden();
});

test('a switch or delete on Boat schedules goes back to Boat schedules', function () {
    $owner = User::factory()->owner()->create();
    PropertySetting::factory()->for($owner->property)->create(['currency' => 'MYR']);
    Feature::for($owner->property)->activate(Transportation::class, ['boat']);
    $departure = TransportDeparture::factory()->for($owner->property)->create();
    $schedules = route('settings.transportation.boat-schedules.index', $owner->property->code);
    $parameters = ['property' => $owner->property->code, 'transportRoute' => $departure->transport_route_id, 'departure' => $departure->id];

    $this->actingAs($owner)
        ->from($schedules)
        ->put(route('settings.transportation.routes.departures.update', $parameters), [
            'direction' => 'in',
            'leaves_at' => '09:00',
            'arrives_at' => '09:45',
            'pickup_point' => 'Kuala Besut jetty',
            'seats' => 20,
            'charge_item_id' => null,
            'active' => false,
        ])
        ->assertRedirect($schedules);

    expect($departure->refresh()->active)->toBeFalse();

    $this->from($schedules)
        ->delete(route('settings.transportation.routes.departures.destroy', $parameters))
        ->assertRedirect($schedules);

    expect(TransportDeparture::query()->find($departure->id))->toBeNull();
});
