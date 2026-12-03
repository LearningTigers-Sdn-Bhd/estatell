<?php

use App\Enums\OccupancyPosition;
use App\Enums\PermissionEnum;
use App\Enums\TimelineOccupancyRows;
use App\Models\BusinessDate;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\TimelineSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/** An owner whose property can open the Timeline: settings, a business date and one room. */
function timelineSettingsOwner(): User
{
    $owner = User::factory()->owner()->create();
    PropertySetting::factory()->for($owner->property)->create();
    BusinessDate::factory()->create(['property_id' => $owner->property_id, 'date' => '2026-10-14']);
    Room::factory()->for($owner->property)->create();

    return $owner;
}

test('the Timeline gets the defaults while the property has no saved settings', function () {
    $owner = timelineSettingsOwner();

    $this->actingAs($owner)
        ->get(route('front-desk.timeline', $owner->property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('timelineSettings', ['occupancyPosition' => 'bottom', 'occupancyRows' => 'split', 'defaultRatePlanId' => null])
            ->where('occupancyPositionOptions', OccupancyPosition::options())
            ->where('occupancyRowsOptions', TimelineOccupancyRows::options())
            ->where('canManageTimelineSettings', true));

    expect(TimelineSetting::query()->count())->toBe(0);
});

test('an owner saves the shared Timeline settings, and the Timeline shows them', function () {
    $owner = timelineSettingsOwner();
    $property = $owner->property;
    $plan = RatePlan::factory()->for($property)->create();
    $timeline = route('front-desk.timeline', $property->code);

    $this->actingAs($owner)->from($timeline)
        ->put(route('settings.timeline.update', $property->code), ['occupancy_position' => 'top'])
        ->assertRedirect($timeline);
    $this->put(route('settings.timeline.update', $property->code), ['default_rate_plan_id' => $plan->id, 'occupancy_rows' => 'both']);

    $settings = $property->timelineSetting()->sole();

    expect($settings->occupancy_position)->toBe(OccupancyPosition::Top)
        ->and($settings->occupancy_rows)->toBe(TimelineOccupancyRows::Both)
        ->and($settings->default_rate_plan_id)->toBe($plan->id)
        ->and(Activity::query()->where('event', 'timeline_settings.updated')->count())->toBe(2);

    $this->get($timeline)
        ->assertInertia(fn (Assert $page) => $page
            ->where('timelineSettings', ['occupancyPosition' => 'top', 'occupancyRows' => 'both', 'defaultRatePlanId' => $plan->id]));
});

test('saving the same values writes and logs nothing', function () {
    $owner = User::factory()->owner()->create();
    TimelineSetting::factory()->for($owner->property)->create(['occupancy_position' => OccupancyPosition::Top]);

    $this->actingAs($owner)
        ->put(route('settings.timeline.update', $owner->property->code), ['occupancy_position' => 'top'])
        ->assertSessionHasNoErrors();

    expect(Activity::query()->where('event', 'timeline_settings.updated')->exists())->toBeFalse();
});

test('the default rate plan must be an active plan of the property', function (Closure $plan) {
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->put(route('settings.timeline.update', $owner->property->code), ['default_rate_plan_id' => $plan($owner->property)->id])
        ->assertSessionHasErrors('default_rate_plan_id');

    expect(TimelineSetting::query()->exists())->toBeFalse();
})->with([
    'another property' => [fn (Property $property) => RatePlan::factory()->create()],
    'archived' => [fn (Property $property) => RatePlan::factory()->for($property)->archived()->create()],
]);

test('an unknown occupancy position or rows choice is refused', function (string $field) {
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->put(route('settings.timeline.update', $owner->property->code), [$field => 'middle'])
        ->assertSessionHasErrors($field);
})->with(['occupancy_position', 'occupancy_rows']);

test('front desk staff see the shared settings but cannot change them', function () {
    $property = timelineSettingsOwner()->property;
    $clerk = User::factory()->for($property)->withPermissions([PermissionEnum::FrontDeskView])->create();

    $this->actingAs($clerk)
        ->get(route('front-desk.timeline', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('canManageTimelineSettings', false));

    $this->put(route('settings.timeline.update', $property->code), ['occupancy_position' => 'top'])
        ->assertForbidden();

    expect(TimelineSetting::query()->exists())->toBeFalse();
});

test('another property cannot be changed', function () {
    $owner = User::factory()->owner()->create();
    $other = Property::factory()->create();

    $this->actingAs($owner)
        ->put(route('settings.timeline.update', $other->code), ['occupancy_position' => 'top'])
        ->assertNotFound();

    expect(TimelineSetting::query()->exists())->toBeFalse();
});
