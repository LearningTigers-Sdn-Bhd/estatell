<?php

use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Reservations\ChangeUnitParty;
use App\Actions\Reservations\CreateReservation;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewReservationData;
use App\Enums\AgeBandPricing;
use App\Enums\SellUnit;
use App\Models\Bed;
use App\Models\PackagePrice;
use App\Models\PropertyAgeGroup;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\RatePlanChildPrice;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Services\Rates\RateQuote;
use Carbon\CarbonImmutable;
use Database\Factories\BookingSourceFactory;

require_once __DIR__.'/../Support/PackageSetup.php';

/*
 * Edge cases of package pricing by pax tier, single supplement and child beds (Tanini price sheets, 30 Nov 2026).
 */

/**
 * @param  array<string, mixed>  $setup
 * @param  list<PackageLineInputData>  $lines
 */
function edgeLeg(array $setup, int $typeId, array $lines): PackageLegInputData
{
    return new PackageLegInputData(propertyId: $setup['kinabatangan']->id, arrivalDate: CarbonImmutable::parse('2026-10-20'), departureDate: CarbonImmutable::parse('2026-10-22'), lines: $lines);
}

test('two solo travellers in two rooms each pay the supplement, and count as 2 pax', function () {
    $setup = packageBookingSetup();
    $setup['plan']->forceFill(['single_supplement' => '100.00'])->save();
    PackagePrice::query()->update(['max_pax' => 2]);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'min_pax' => 3, 'amount' => '500.00']);
    $type = $setup['roomTypes']['kinabatangan']->id;

    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup, legs: [edgeLeg($setup, $type, [new PackageLineInputData($type, 1), new PackageLineInputData($type, 1)])]));

    expect($result->isRefused())->toBeFalse()
        ->and((string) UnitNight::query()->sum('amount'))->toBe('1600.00');
});

test('a gap between tiers refuses a party in the gap', function () {
    $setup = packageBookingSetup();
    PackagePrice::query()->update(['max_pax' => 2]);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'min_pax' => 6, 'max_pax' => 8, 'amount' => '500.00']);
    $type = $setup['roomTypes']['kinabatangan']->id;

    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup, legs: [edgeLeg($setup, $type, [new PackageLineInputData($type, 2), new PackageLineInputData($type, 2)])]));

    expect($result->refusal)->toBe(RateQuote::REFUSAL_PACKAGE_PRICE_MISSING);
});

test('a unit of no adults is refused on a room type sold by the room, and two children in one bed are refused', function () {
    $setup = packageBookingSetup();
    $type = $setup['roomTypes']['kinabatangan']->id;
    $child = PropertyAgeGroup::factory()->create(['property_id' => $setup['kinabatangan']->id, 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->create(['rate_plan_id' => $setup['plan']->id, 'property_age_group_id' => $child->id, 'pricing' => AgeBandPricing::Fixed, 'value' => '100.00']);

    $room = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup, legs: [edgeLeg($setup, $type, [new PackageLineInputData($type, 0, [8])])]));

    expect($room->refusal)->toBe(RateQuote::REFUSAL_ADULTS_REQUIRED);
});

test('a child bed cannot be changed to two children', function () {
    $setup = packageBookingSetup();
    $kinabatangan = $setup['kinabatangan'];
    $dorm = RoomType::factory()->for($kinabatangan)->create(['sell_unit' => SellUnit::Bed]);
    Bed::factory()->count(4)->create(['room_id' => Room::factory()->for($kinabatangan)->create(['room_type_id' => $dorm->id])->id]);
    $setup['plan']->roomTypes()->attach($dorm);
    $child = PropertyAgeGroup::factory()->create(['property_id' => $kinabatangan->id, 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->create(['rate_plan_id' => $setup['plan']->id, 'property_age_group_id' => $child->id, 'pricing' => AgeBandPricing::Fixed, 'value' => '100.00']);
    PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $dorm->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'amount' => '400.00']);

    $result = app(CreatePackageBooking::class)($setup['manager'], $kinabatangan, packageBookingData($setup, legs: [edgeLeg($setup, $dorm->id, PackageLineInputData::forRoom($dorm, $dorm->id, 1, [8]))]));
    $childBed = $result->seller->units()->where('adults', 0)->sole();

    expect(app(ChangeUnitParty::class)($setup['manager'], $childBed, 0, [8, 9])->refusal)->toBe('party_bed_unit')
        ->and($childBed->fresh()->children)->toBe(1);
});

test('the package page refuses a child age over 17 and a room with 11 children', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.package.quote', $setup['kinabatangan']->code), ['rate_plan_id' => $setup['plan']->id, 'start_date' => '2026-10-20', 'room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'rooms' => [['adults' => 2, 'child_ages' => [18]], ['adults' => 1, 'child_ages' => array_fill(0, 11, 5)]]])
        ->assertJsonValidationErrors(['rooms.0.child_ages.0', 'rooms.1.child_ages']);
});

test('the booking form quote ignores a party on a plan that is not a package', function () {
    $setup = packageBookingSetup();
    $plan = $setup['partnerPlan'];

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.quote', $setup['sepilok']->code), ['room_type_id' => $setup['roomTypes']['sepilok']->id, 'rate_plan_id' => $plan->id, 'arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22', 'adults' => 2, 'party' => ['adults' => 9]])
        ->assertOk()->assertJsonPath('unitTotal', '0.00');
});

test('a party of 0 adults sent to the quote is a validation error, not a crash', function () {
    $setup = packageBookingSetup();

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.quote', $setup['kinabatangan']->code), ['room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'rate_plan_id' => $setup['plan']->id, 'arrival_date' => '2026-10-20', 'departure_date' => '2026-10-24', 'adults' => 2, 'party' => ['adults' => 0]])
        ->assertJsonValidationErrors(['party.adults']);
});

test('a child bed on a nightly per-bed plan through the normal booking is the bed rate', function () {
    $setup = packageBookingSetup();
    $kinabatangan = $setup['kinabatangan'];
    $dorm = RoomType::factory()->for($kinabatangan)->create(['sell_unit' => SellUnit::Bed]);
    Bed::factory()->count(2)->create(['room_id' => Room::factory()->for($kinabatangan)->create(['room_type_id' => $dorm->id])->id]);
    $bedPlan = RatePlan::factory()->perBed()->for($kinabatangan)->create();
    $bedPlan->roomTypes()->attach($dorm);
    foreach (['2026-10-20', '2026-10-21'] as $date) {
        Rate::factory()->create(['rate_plan_id' => $bedPlan->id, 'room_type_id' => $dorm->id, 'date' => $date, 'amount' => '40.00']);
    }

    $result = app(CreateReservation::class)($setup['manager'], $kinabatangan, NewReservationData::from([
        'bookerGuestId' => $setup['guest']->id,
        'bookingSource' => BookingSourceFactory::directFor($kinabatangan->id),
        'units' => [['roomTypeId' => $dorm->id, 'ratePlanId' => $bedPlan->id, 'arrivalDate' => '2026-10-20', 'departureDate' => '2026-10-22', 'adults' => 0, 'childAges' => [8]]],
    ]));

    expect($result->isRefused())->toBeFalse()
        ->and((string) UnitNight::query()->sum('amount'))->toBe('80.00');
});

test('the booking quote prices a child bed of 0 adults, and refuses 0 adults with no child', function () {
    $setup = packageBookingSetup();
    $kinabatangan = $setup['kinabatangan'];
    $dorm = RoomType::factory()->for($kinabatangan)->create(['sell_unit' => SellUnit::Bed]);
    Bed::factory()->count(2)->create(['room_id' => Room::factory()->for($kinabatangan)->create(['room_type_id' => $dorm->id])->id]);
    $bedPlan = RatePlan::factory()->perBed()->for($kinabatangan)->create();
    $bedPlan->roomTypes()->attach($dorm);
    foreach (['2026-10-20', '2026-10-21'] as $date) {
        Rate::factory()->create(['rate_plan_id' => $bedPlan->id, 'room_type_id' => $dorm->id, 'date' => $date, 'amount' => '40.00']);
    }
    $body = ['room_type_id' => $dorm->id, 'rate_plan_id' => $bedPlan->id, 'arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22', 'adults' => 0];

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.quote', $kinabatangan->code), [...$body, 'child_ages' => [8]])
        ->assertOk()->assertJsonPath('lineTotal', '80.00');

    $this->actingAs($setup['manager'])
        ->postJson(route('reservations.quote', $kinabatangan->code), $body)
        ->assertJsonValidationErrors(['adults']);
});
