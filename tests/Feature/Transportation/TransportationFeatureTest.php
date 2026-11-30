<?php

use App\Features\Transportation;
use App\Models\PropertySetting;
use App\Models\TransportRoute;
use App\Models\User;
use Laravel\Pennant\Feature;

test('each Transportation mode opens only its own screens', function () {
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create();
    Feature::for($property)->activate(Transportation::class, ['road']);

    $boatRoute = TransportRoute::factory()->for($property)->create();

    $this->actingAs($owner)->get(route('settings.transportation.routes.schedule', [$property->code, $boatRoute]))->assertNotFound();
    $this->actingAs($owner)->get(route('settings.boats.fares.index', $property->code))->assertNotFound();
    $this->actingAs($owner)->get(route('settings.transfers.routes.index', $property->code))->assertRedirect(route('settings.transportation.routes.index', $property->code));

    Feature::for($property)->activate(Transportation::class, ['boat']);

    $this->actingAs($owner)->get(route('settings.transportation.routes.schedule', [$property->code, $boatRoute]))->assertOk();
    $this->actingAs($owner)->get(route('settings.transfers.routes.index', $property->code))->assertNotFound();
});
