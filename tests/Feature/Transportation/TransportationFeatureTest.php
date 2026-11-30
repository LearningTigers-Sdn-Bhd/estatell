<?php

use App\Features\Transportation;
use App\Models\PropertySetting;
use App\Models\User;
use Laravel\Pennant\Feature;

test('each Transportation mode opens only its own screens', function () {
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create();
    Feature::for($property)->activate(Transportation::class, ['road']);

    $this->actingAs($owner)->get(route('settings.boats.boats.index', $property->code))->assertNotFound();
    $this->actingAs($owner)->get(route('settings.transfers.drivers.index', $property->code))->assertOk();

    Feature::for($property)->activate(Transportation::class, ['boat']);

    $this->actingAs($owner)->get(route('settings.boats.boats.index', $property->code))->assertOk();
    $this->actingAs($owner)->get(route('settings.transfers.drivers.index', $property->code))->assertNotFound();
});
