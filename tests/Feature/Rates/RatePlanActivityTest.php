<?php

use App\Features\Facilities;
use App\Models\Facility;
use App\Models\FacilitySession;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RatePlan;
use App\Models\RatePlanActivity;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

/** @return array{0: User, 1: Property, 2: RatePlan} */
function activitySetup(bool $facilities = true): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create();
    $plan = RatePlan::factory()->for($property)->package(nights: 3)->create();

    if ($facilities) {
        Feature::for($property)->activate(Facilities::class);
    }

    return [$owner, $property, $plan];
}

/** @return array<string, mixed> */
function activityRow(Facility $facility, array $overrides = []): array
{
    return [
        'id' => null,
        'facility_id' => $facility->id,
        'facility_session_id' => null,
        'day_offset' => 0,
        'is_default_selected' => true,
        ...$overrides,
    ];
}

test('the activities tab lists the plan activities in order with the pickable facilities and their sessions', function () {
    [$owner, $property, $plan] = activitySetup();
    $safari = Facility::factory()->create(['property_id' => $property->id, 'name' => 'River safari']);
    $session = FacilitySession::factory()->create(['facility_id' => $safari->id, 'starts_at' => '16:00', 'ends_at' => '18:00']);
    $usedButOff = Facility::factory()->create(['property_id' => $property->id, 'name' => 'Old kayak', 'active' => false]);
    Facility::factory()->create(['property_id' => $property->id, 'name' => 'Unused and off', 'active' => false]);
    Facility::factory()->create(['name' => 'Other property']);
    RatePlanActivity::factory()->for($plan)->create(['facility_id' => $usedButOff->id, 'position' => 1]);
    RatePlanActivity::factory()->for($plan)->create(['facility_id' => $safari->id, 'facility_session_id' => $session->id, 'day_offset' => 1, 'position' => 0]);

    $this->actingAs($owner)
        ->get(route('settings.rate-plans.activities.edit', [$property->code, $plan]))
        ->assertInertia(fn (Assert $page) => $page->component('settings/rate-plans/activities')
            ->where('facilitiesEnabled', true)
            ->where('activities.0.facilityId', $safari->id)
            ->where('activities.0.facilitySessionId', $session->id)
            ->where('activities.0.dayOffset', 1)
            ->where('activities.1.facilityId', $usedButOff->id)
            ->has('facilities', 2)
            ->where('facilities', fn ($facilities): bool => collect($facilities)->pluck('name')->sort()->values()->all() === ['Old kayak', 'River safari']
                && collect($facilities)->firstWhere('name', 'River safari')['sessions'][0]['startsAt'] === '16:00'));
});

test('with the facilities feature off the tab lists nothing and saving is not found', function () {
    [$owner, $property, $plan] = activitySetup(facilities: false);
    $facility = Facility::factory()->create(['property_id' => $property->id]);

    $this->actingAs($owner)
        ->get(route('settings.rate-plans.activities.edit', [$property->code, $plan]))
        ->assertInertia(fn (Assert $page) => $page->where('facilitiesEnabled', false)->has('activities', 0)->has('facilities', 0));

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.activities.update', [$property->code, $plan]), ['activities' => [activityRow($facility)]])
        ->assertNotFound();

    expect(RatePlanActivity::query()->count())->toBe(0);
});

test('a plan that is not a package has no activities tab', function () {
    [$owner, $property] = activitySetup();
    $nightly = RatePlan::factory()->for($property)->create();

    $this->actingAs($owner)->get(route('settings.rate-plans.activities.edit', [$property->code, $nightly]))->assertNotFound();
});

test('activities are saved as one ordered list: added, changed, reordered and removed rows, and logged once', function () {
    [$owner, $property, $plan] = activitySetup();
    $safari = Facility::factory()->create(['property_id' => $property->id]);
    $walk = Facility::factory()->create(['property_id' => $property->id]);
    $session = FacilitySession::factory()->create(['facility_id' => $walk->id]);
    $kept = RatePlanActivity::factory()->for($plan)->create(['facility_id' => $safari->id, 'position' => 0]);
    $removed = RatePlanActivity::factory()->for($plan)->create(['facility_id' => $walk->id, 'position' => 1]);

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.activities.update', [$property->code, $plan]), ['activities' => [
            activityRow($walk, ['facility_session_id' => $session->id, 'day_offset' => 2, 'is_default_selected' => false]),
            activityRow($safari, ['id' => $kept->id, 'day_offset' => 1]),
        ]])
        ->assertRedirect(route('settings.rate-plans.activities.edit', [$property->code, $plan]))
        ->assertInertiaFlash('toast.type', 'success');

    $rows = $plan->activities()->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->facility_id)->toBe($walk->id)
        ->and($rows[0]->facility_session_id)->toBe($session->id)
        ->and($rows[0]->day_offset)->toBe(2)
        ->and($rows[0]->is_default_selected)->toBeFalse()
        ->and($rows[0]->property_id)->toBe($property->id)
        ->and($rows[1]->id)->toBe($kept->id)
        ->and($rows[1]->day_offset)->toBe(1)
        ->and($rows[1]->position)->toBe(1)
        ->and(RatePlanActivity::query()->find($removed->id))->toBeNull()
        ->and(Activity::query()->where('event', 'rate_plan.activities_updated')->count())->toBe(1);
});

test('a save that changes nothing is not logged', function () {
    [$owner, $property, $plan] = activitySetup();
    $safari = Facility::factory()->create(['property_id' => $property->id]);
    $row = RatePlanActivity::factory()->for($plan)->create(['facility_id' => $safari->id]);

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.activities.update', [$property->code, $plan]), ['activities' => [activityRow($safari, ['id' => $row->id])]])
        ->assertInertiaFlash('toast.type', 'success');

    expect(Activity::query()->where('event', 'rate_plan.activities_updated')->exists())->toBeFalse();
});

test('a save is refused for a session of another facility, an inactive facility, a foreign row id or an archived plan', function (string $case) {
    [$owner, $property, $plan] = activitySetup();
    $safari = Facility::factory()->create(['property_id' => $property->id]);
    $otherSession = FacilitySession::factory()->create(['facility_id' => Facility::factory()->create(['property_id' => $property->id])->id]);
    $off = Facility::factory()->create(['property_id' => $property->id, 'active' => false]);
    $foreignRow = RatePlanActivity::factory()->for(RatePlan::factory()->for($property)->package())->create(['facility_id' => $safari->id]);

    $row = match ($case) {
        'session' => activityRow($safari, ['facility_session_id' => $otherSession->id]),
        'inactive' => activityRow($off),
        'foreign id' => activityRow($safari, ['id' => $foreignRow->id]),
        'archived' => activityRow($safari),
    };

    if ($case === 'archived') {
        $plan->update(['archived_at' => now()]);
    }

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.activities.update', [$property->code, $plan]), ['activities' => [$row]])
        ->assertInertiaFlash('toast.type', 'error');

    expect($plan->activities()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'rate_plan.activities_updated')->exists())->toBeFalse();
})->with(['session', 'inactive', 'foreign id', 'archived']);

test('a facility of another property is refused by validation', function () {
    [$owner, $property, $plan] = activitySetup();

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.activities.update', [$property->code, $plan]), ['activities' => [activityRow(Facility::factory()->create())]])
        ->assertSessionHasErrors('activities.0.facility_id');
});

test('staff without settings.manage cannot open or save the tab, and another property returns 404', function () {
    [, $property, $plan] = activitySetup();
    $staff = User::factory()->for($property)->withPermissions(['reservations.view'])->create();
    $other = User::factory()->owner()->create();

    $this->actingAs($staff)->get(route('settings.rate-plans.activities.edit', [$property->code, $plan]))->assertForbidden();
    $this->actingAs($staff)->put(route('settings.rate-plans.activities.update', [$property->code, $plan]), ['activities' => []])->assertForbidden();
    $this->actingAs($other)->get(route('settings.rate-plans.activities.edit', [$other->property->code, $plan]))->assertNotFound();
});
