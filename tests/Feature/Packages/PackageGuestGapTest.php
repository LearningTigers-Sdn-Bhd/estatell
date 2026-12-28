<?php

use App\Actions\Packages\CreatePackageBooking;
use App\Enums\AgeBandPricing;
use App\Enums\PackageUnit;
use App\Enums\PricingBasis;
use App\Models\PackagePrice;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlanChildPrice;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use Database\Factories\BookingSourceFactory;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/../Support/PackageSetup.php';
require_once __DIR__.'/../Support/PortalBookingSetup.php';

/*
 * The booking error when a package has a price for the dates but not for the number of guests (Tanini TK09).
 */

/**
 * The package of `packageBookingSetup()`, priced for October 2026 for these guest ranges only.
 *
 * @param  list<array{0: int|null, 1: int|null}>  $ranges
 * @return array<string, mixed>
 */
function guestGapSetup(array $ranges): array
{
    $setup = packageBookingSetup();
    PackagePrice::query()->delete();

    foreach ($ranges as [$min, $max]) {
        PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'min_pax' => $min, 'max_pax' => $max, 'amount' => '700.00']);
    }

    return $setup;
}

/**
 * The unit fields of the package, as the booking form and Add room send them.
 *
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function guestGapUnit(array $setup, array $overrides = []): array
{
    return [
        'room_type_id' => $setup['roomTypes']['kinabatangan']->id,
        'rate_plan_id' => $setup['plan']->id,
        'arrival_date' => '2026-10-20',
        'departure_date' => '2026-10-24',
        'adults' => 2,
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $overrides
 */
function guestGapQuote(array $setup, array $overrides = []): TestResponse
{
    return test()->actingAs($setup['manager'])->postJson(route('reservations.quote', $setup['kinabatangan']->code), guestGapUnit($setup, $overrides));
}

test('the booking form names the guest count and the ranges the package is priced for', function (array $ranges, int $adults, string $message) {
    $setup = guestGapSetup($ranges);

    guestGapQuote($setup, ['adults' => $adults])->assertOk()->assertJsonPath('errors.form', $message);
})->with([
    'priced for 1 guest' => [[[1, 1]], 2, 'No price for 2 guests. This package is priced for 1 guest only.'],
    'one range' => [[[3, 5]], 2, 'No price for 2 guests. This package is priced for 3–5 guests only.'],
    'a gap between ranges' => [[[3, 5], [1, 1]], 2, 'No price for 2 guests. This package is priced for 1 and 3–5 guests.'],
    'three ranges, the last one open' => [[[2, 2], [3, 5], [6, null]], 1, 'No price for 1 guest. This package is priced for 2, 3–5 and 6 or more guests.'],
    'a range with no fewest' => [[[null, 1]], 2, 'No price for 2 guests. This package is priced for 1 guest only.'],
]);

test('dates with no price keep the dates message', function () {
    $setup = guestGapSetup([[1, 1]]);

    guestGapQuote($setup, ['arrival_date' => '2026-11-10', 'departure_date' => '2026-11-14'])
        ->assertJsonPath('errors.form', 'The package has no price for these dates.');
});

test('a booking with children counts paying guests, without an infant who stays free', function () {
    $setup = guestGapSetup([[1, 1]]);
    $infant = PropertyAgeGroup::factory()->create(['property_id' => $setup['kinabatangan']->id, 'min_age' => 0, 'max_age' => 3]);
    $child = PropertyAgeGroup::factory()->create(['property_id' => $setup['kinabatangan']->id, 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->create(['rate_plan_id' => $setup['plan']->id, 'property_age_group_id' => $infant->id, 'pricing' => AgeBandPricing::Free, 'value' => null]);
    RatePlanChildPrice::factory()->create(['rate_plan_id' => $setup['plan']->id, 'property_age_group_id' => $child->id, 'pricing' => AgeBandPricing::Fixed, 'value' => '100.00']);

    guestGapQuote($setup, ['child_ages' => [2, 8]])
        ->assertJsonPath('errors.form', 'No price for 3 paying guests. This package is priced for 1 guest only.');
});

test('the package booking page names the guest count in its price and when saving', function () {
    $setup = guestGapSetup([[1, 1]]);
    $message = 'No price for 2 guests. This package is priced for 1 guest only.';

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.package.quote', $setup['kinabatangan']->code), [
            'rate_plan_id' => $setup['plan']->id,
            'start_date' => '2026-10-20',
            'room_type_id' => $setup['roomTypes']['kinabatangan']->id,
            'rooms' => [['adults' => 2]],
        ])
        ->assertJson(['total' => null, 'error' => $message]);

    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup));

    expect($result->detail)->toBe($message)
        ->and(Reservation::query()->count())->toBe(0);
});

test('a new booking names the guest count and saves nothing', function () {
    $setup = guestGapSetup([[1, 1]]);
    $line = array_diff_key(guestGapUnit($setup, ['child_ages' => [], 'beds' => 1]), ['arrival_date' => true, 'departure_date' => true]);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.store', $setup['kinabatangan']->code), [
            'arrival_date' => '2026-10-20',
            'departure_date' => '2026-10-24',
            'booking_source_id' => BookingSourceFactory::directFor($setup['kinabatangan']->id)->id,
            'lines' => [$line],
            'guests' => [['guest_id' => $setup['guest']->id, 'unit_index' => 0]],
        ])
        ->assertSessionHasErrors(['form' => 'No price for 2 guests. This package is priced for 1 guest only.']);

    expect(Reservation::query()->count())->toBe(0);
});

test('Add room names the guest count and adds nothing', function () {
    $setup = guestGapSetup([[1, 1]]);
    $reservation = Reservation::factory()->create(['property_id' => $setup['kinabatangan']->id]);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.units.store', ['property' => $setup['kinabatangan']->code, 'reservation' => $reservation->id]), guestGapUnit($setup, ['child_ages' => []]))
        ->assertSessionHasErrors(['form' => 'No price for 2 guests. This package is priced for 1 guest only.']);

    expect($reservation->units()->count())->toBe(0);
});

test('Change guests names the guest count and keeps the guests', function () {
    $setup = guestGapSetup([[2, 2]]);
    $setup['roomTypes']['kinabatangan']->update(['max_adults' => 3]);
    $unit = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup))->seller->units()->sole();
    $route = fn (string $name): string => route($name, ['property' => $setup['kinabatangan']->code, 'reservation' => $unit->reservation_id, 'unit' => $unit->id]);
    $message = 'No price for 3 guests. This package is priced for 2 guests only.';

    $this->actingAs($setup['manager'])->postJson($route('reservations.units.party.preview'), ['adults' => 3, 'child_ages' => []])->assertSee($message);
    $this->actingAs($setup['manager'])->put($route('reservations.units.party'), ['adults' => 3, 'child_ages' => []])->assertSessionHasErrors(['form' => $message]);

    expect(ReservationUnit::query()->findOrFail($unit->id)->adults)->toBe(2);
});

test('an agent in the portal does not see the guest ranges', function () {
    $setup = portalBookingSetup();
    $setup['plan']->forceFill(['pricing_basis' => PricingBasis::Package, 'package_unit' => PackageUnit::PerGuest, 'fixed_nights' => 2])->save();
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $setup['roomType']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'min_pax' => 5, 'max_pax' => 8]);

    $this->actingAs($setup['portalUser'])
        ->postJson(route('portal.bookings.offers', $setup['property']), ['arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22', 'lines' => [portalRoomLine($setup)]])
        ->assertOk()
        ->assertSee('The package has no price for these dates.')
        ->assertDontSee('This package is priced for');
});
