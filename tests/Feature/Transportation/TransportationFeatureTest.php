<?php

use App\Features\Transportation;
use App\Models\PropertySetting;
use App\Models\TransportRoute;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

test('each Transportation mode opens only its own screens', function () {
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create();
    Feature::for($property)->activate(Transportation::class, ['road']);

    $boatRoute = TransportRoute::factory()->for($property)->create();

    $this->actingAs($owner)->get(route('settings.transportation.routes.schedule', [$property->code, $boatRoute]))->assertNotFound();
    $this->actingAs($owner)->get(route('settings.transportation.fares.index', $property->code))->assertInertia(fn (Assert $page) => $page->where('charter', null));
    $this->actingAs($owner)->put(route('settings.transportation.charter', $property->code), ['charge_item_id' => null])->assertNotFound();
    $this->actingAs($owner)->get(route('settings.transfers.routes.index', $property->code))->assertRedirect(route('settings.transportation.routes.index', $property->code));

    Feature::for($property)->activate(Transportation::class, ['boat']);

    $this->actingAs($owner)->get(route('settings.transportation.routes.schedule', [$property->code, $boatRoute]))->assertOk();
    $this->actingAs($owner)->get(route('settings.transfers.routes.index', $property->code))->assertNotFound();
});
