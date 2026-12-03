<?php

use App\Enums\PackageDropOutPricing;
use App\Models\RatePlan;
use App\Models\User;

test('a package saves its Extra nights plan and what happens when guests drop out', function () {
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    $package = RatePlan::factory()->for($property)->package(nights: 2)->create(['name' => 'Civet 3D2N']);
    $additional = RatePlan::factory()->for($property)->create(['name' => 'Additional night']);
    $otherPackage = RatePlan::factory()->for($property)->package(nights: 1)->create(['name' => 'Civet 2D1N']);
    $body = ['name' => 'Civet 3D2N', 'fixed_nights' => 2];

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.update', [$property->code, $package]), [...$body, 'extra_night_rate_plan_id' => $additional->id, 'extra_bed_night_rate_plan_id' => $additional->id, 'drop_out_pricing' => 'reprice'])
        ->assertSessionHasNoErrors();

    expect($package->refresh()->extra_night_rate_plan_id)->toBe($additional->id)
        ->and($package->extra_bed_night_rate_plan_id)->toBe($additional->id)
        ->and($package->drop_out_pricing)->toBe(PackageDropOutPricing::Reprice);

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.update', [$property->code, $package]), [...$body, 'extra_night_rate_plan_id' => $otherPackage->id])
        ->assertSessionHasErrors(['extra_night_rate_plan_id' => 'Pick an active nightly rate plan of this property.']);

    $this->actingAs($owner)
        ->get(route('settings.rate-plans.edit', [$property->code, $package]))
        ->assertInertia(fn ($page) => $page->where('ratePlan.dropOutPricing', 'reprice')
            ->where('extraNightOptions', [['value' => (string) $additional->id, 'label' => 'Additional night']]));
});
