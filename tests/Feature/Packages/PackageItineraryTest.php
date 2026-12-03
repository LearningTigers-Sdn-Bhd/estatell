<?php

use App\Enums\DefaultRoleEnum;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/GroupSetup.php';

/**
 * A Kinabatangan package and a complimentary plan at Sepilok. The Sepilok manager also manages Kinabatangan.
 *
 * @return array<string, mixed>
 */
function itinerarySetup(): array
{
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);

    return [
        ...$setup,
        'plan' => RatePlan::factory()->for($setup['kinabatangan'])->package(nights: 4)->create(),
        'partnerPlan' => RatePlan::factory()->for($setup['sepilok'])->create(['name' => 'Package stay', 'is_complimentary' => true]),
    ];
}

/**
 * @param  array<string, mixed>  $setup
 * @return list<array<string, mixed>>
 */
function itineraryLegs(array $setup): array
{
    return [
        ['property_id' => null, 'partner_rate_plan_id' => null, 'default_nights' => 1, 'third_party_name' => 'Hotel Sixty3'],
        ['property_id' => $setup['sepilok']->id, 'partner_rate_plan_id' => $setup['partnerPlan']->id, 'default_nights' => 2, 'third_party_name' => null],
        ['property_id' => $setup['kinabatangan']->id, 'partner_rate_plan_id' => null, 'default_nights' => 2, 'third_party_name' => null],
    ];
}

function saveItinerary(array $setup, array $legs, ?object $actor = null)
{
    return test()->actingAs($actor ?? $setup['manager'])
        ->put(route('settings.rate-plans.itinerary.update', [$setup['kinabatangan']->code, $setup['plan']]), ['legs' => $legs]);
}

test('the itinerary tab lists the lodges the user may use, with their complimentary plans', function () {
    $setup = itinerarySetup();
    RatePlan::factory()->for($setup['sepilok'])->create(['name' => 'Rack rate']);

    $this->actingAs($setup['manager'])
        ->get(route('settings.rate-plans.itinerary.edit', [$setup['kinabatangan']->code, $setup['plan']]))
        ->assertInertia(fn (Assert $page) => $page->component('settings/rate-plans/itinerary')
            ->has('lodges', 2)
            ->where('lodges.0.id', $setup['kinabatangan']->id)
            ->where('lodges.0.isSeller', true)
            ->where('lodges.1.id', $setup['sepilok']->id)
            ->where('lodges.1.plans', [['value' => (string) $setup['partnerPlan']->id, 'label' => 'Package stay']]));

    $this->actingAs($setup['kinabatanganOwner'])
        ->get(route('settings.rate-plans.itinerary.edit', [$setup['kinabatangan']->code, $setup['plan']]))
        ->assertInertia(fn (Assert $page) => $page->has('lodges', 1));
});

test('the itinerary is saved in order and logged once', function () {
    $setup = itinerarySetup();

    saveItinerary($setup, itineraryLegs($setup))->assertInertiaFlash('toast.type', 'success');
    saveItinerary($setup, itineraryLegs($setup))->assertInertiaFlash('toast.type', 'success');

    $legs = $setup['plan']->packageLegs()->get();

    expect($legs)->toHaveCount(3)
        ->and($legs[0]->third_party_name)->toBe('Hotel Sixty3')
        ->and($legs[0]->leg_property_id)->toBeNull()
        ->and($legs[1]->partner_rate_plan_id)->toBe($setup['partnerPlan']->id)
        ->and($legs[2]->leg_property_id)->toBe($setup['kinabatangan']->id)
        ->and($legs[2]->partner_rate_plan_id)->toBeNull()
        ->and(Activity::query()->where('event', 'rate_plan.package_legs_updated')->count())->toBe(1);
});

test('an empty itinerary makes it a one-lodge package again', function () {
    $setup = itinerarySetup();
    saveItinerary($setup, itineraryLegs($setup));

    saveItinerary($setup, [])->assertInertiaFlash('toast.type', 'success');

    expect(RatePlanPackageLeg::query()->exists())->toBeFalse();
});

test('a bad itinerary is refused and nothing changes', function (string $case) {
    $setup = itinerarySetup();
    $legs = itineraryLegs($setup);
    $nightly = RatePlan::factory()->for($setup['sepilok'])->create();

    $legs = match ($case) {
        'no own stay' => array_slice($legs, 0, 2),
        'partner twice' => [...$legs, $legs[1]],
        'plan not complimentary' => [$legs[0], [...$legs[1], 'partner_rate_plan_id' => $nightly->id], $legs[2]],
        'no partner plan' => [$legs[0], [...$legs[1], 'partner_rate_plan_id' => null], $legs[2]],
    };

    saveItinerary($setup, $legs)->assertInertiaFlash('toast.type', 'error');

    expect(RatePlanPackageLeg::query()->exists())->toBeFalse();
})->with(['no own stay', 'partner twice', 'plan not complimentary', 'no partner plan']);

test('a partner lodge the user has no access to is refused', function () {
    $setup = itinerarySetup();

    saveItinerary($setup, itineraryLegs($setup), $setup['kinabatanganOwner'])->assertInertiaFlash('toast.type', 'error');

    expect(RatePlanPackageLeg::query()->exists())->toBeFalse();
});

test('a third-party stay needs a hotel name', function () {
    $setup = itinerarySetup();
    $legs = itineraryLegs($setup);
    $legs[0]['third_party_name'] = '';

    saveItinerary($setup, $legs)->assertSessionHasErrors('legs.0.third_party_name');
});
