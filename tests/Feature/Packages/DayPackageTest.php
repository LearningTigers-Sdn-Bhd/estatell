<?php

use App\Enums\AgeBandPricing;
use App\Models\Facility;
use App\Models\PackagePrice;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\PropertySetting;
use App\Models\RatePlan;
use App\Models\RatePlanChildPrice;
use App\Models\User;
use App\Services\Packages\PackagePriceQuote;
use App\Services\Reservations\ReservationFormOptions;
use Carbon\CarbonImmutable;

/**
 * TK07 Kinabatangan River Day Trip (published, 2027–2028 sheet): adults 398 / 344 / 290, children 318 / 275 / 232 by
 * pax tier, infants free, single supplement 288. A day package: 0 nights, price rows with no room type.
 *
 * @return array{0: Property, 1: RatePlan}
 */
function tk07(): array
{
    $property = Property::factory()->create();
    PropertySetting::factory()->for($property)->create();
    $plan = RatePlan::factory()->for($property)->package(nights: 0)->create(['name' => 'TK07 Kinabatangan River Day Trip', 'single_supplement' => '288.00']);
    $infant = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Infant', 'min_age' => 0, 'max_age' => 3]);
    $child = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Child', 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->for($plan)->for($infant, 'ageGroup')->create(['pricing' => AgeBandPricing::Free, 'value' => null]);
    RatePlanChildPrice::factory()->for($plan)->for($child, 'ageGroup')->create(['pricing' => AgeBandPricing::Fixed, 'value' => '318.00']);

    foreach ([[null, 2, '398.00', '318.00'], [3, 5, '344.00', '275.00'], [6, 8, '290.00', '232.00']] as [$min, $max, $adult, $childAmount]) {
        $row = PackagePrice::factory()->for($plan)->create(['room_type_id' => null, 'arrival_from' => '2027-01-01', 'arrival_to' => '2028-12-31', 'min_pax' => $min, 'max_pax' => $max, 'amount' => $adult]);
        $row->childAmounts()->create(['property_age_group_id' => $child->id, 'amount' => $childAmount]);
    }

    return [$property, $plan];
}

test('a day tour is priced from its sheet by pax tier, with children, free infants and the single supplement', function (int $adults, array $ages, string $expected, int $paying) {
    [, $plan] = tk07();

    $quote = app(PackagePriceQuote::class)->dayTour($plan, CarbonImmutable::parse('2027-03-10'), $adults, $ages);

    expect($quote->total)->toBe($expected)
        ->and($quote->payingPax)->toBe($paying);
})->with([
    '2 adults' => [2, [], '796.00', 2],
    '1 adult: supplement' => [1, [], '686.00', 1],
    '1 adult and a child of 6: no supplement' => [1, [6], '716.00', 2],
    '2 adults, a child and an infant (3 paying)' => [2, [8, 2], '963.00', 3],
    '6 adults' => [6, [], '1740.00', 6],
]);

test('a day tour with no price for the party is refused', function () {
    [, $plan] = tk07();

    expect(app(PackagePriceQuote::class)->dayTour($plan, CarbonImmutable::parse('2027-03-10'), 9, []))->toBeNull()
        ->and(app(PackagePriceQuote::class)->dayTour($plan, CarbonImmutable::parse('2029-01-10'), 2, []))->toBeNull();
});

test('a day package is not offered for stays', function () {
    [$property, $plan] = tk07();
    $stay = RatePlan::factory()->for($property)->package(nights: 2)->create();

    $offered = collect(app(ReservationFormOptions::class)->addUnit($property)->ratePlans)->pluck('id');

    expect($offered)->toContain($stay->id)->not->toContain($plan->id)
        ->and(RatePlan::query()->dayPackages()->pluck('id')->all())->toBe([$plan->id]);
});

test('a day package can name its facility; a package with nights cannot', function () {
    [$property, $plan] = tk07();
    $owner = User::factory()->owner()->for($property)->create();
    $boat = Facility::factory()->for($property)->create(['name' => 'River boat']);
    $stay = RatePlan::factory()->for($property)->package(nights: 2)->create(['name' => 'Civet 3D2N']);

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.update', [$property->code, $plan]), ['name' => $plan->name, 'fixed_nights' => 0, 'tour_facility_id' => $boat->id])
        ->assertSessionHasNoErrors();

    expect($plan->refresh()->tour_facility_id)->toBe($boat->id);

    $this->actingAs($owner)
        ->put(route('settings.rate-plans.update', [$property->code, $stay]), ['name' => 'Civet 3D2N', 'fixed_nights' => 2, 'tour_facility_id' => $boat->id])
        ->assertSessionHasErrors('tour_facility_id');
});
