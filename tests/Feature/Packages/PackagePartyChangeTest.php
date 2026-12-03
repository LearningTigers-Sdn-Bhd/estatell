<?php

use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Reservations\ChangeUnitParty;
use App\Enums\PackageDropOutPricing;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\PropertyAgeGroup;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\ReservationUnit;
use App\Models\UnitNight;
use App\Services\Packages\PackagePartyPrice;

require_once __DIR__.'/../Support/PackageSetup.php';

/**
 * The 5D4N package booked for 2 adults (700.00 each): its selling stay has 2 of the 4 nights, at 700.00 each.
 *
 * @return array{0: array<string, mixed>, 1: ReservationUnit}
 */
function partyPackage(): array
{
    $setup = packageBookingSetup();
    $setup['roomTypes']['kinabatangan']->update(['max_adults' => 3]);
    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup));

    return [$setup, $result->seller->units()->sole()];
}

/**
 * @return list<string>
 */
function partyNights(ReservationUnit $unit): array
{
    return UnitNight::query()->where('reservation_unit_id', $unit->id)->orderBy('date')->pluck('override_amount')->all();
}

test('a guest added to a package pays their package price, though the selling stay has fewer nights than the package', function () {
    [$setup, $unit] = partyPackage();

    $result = app(ChangeUnitParty::class)($setup['manager'], $unit, 3, []);

    expect($result->isRefused())->toBeFalse()
        ->and(partyNights($unit))->toBe(['1050.00', '1050.00'])
        ->and(UnitNight::query()->where('reservation_unit_id', $unit->id)->pluck('amount')->all())->toBe(['1050.00', '1050.00']);
});

test('a guest who drops out keeps the package price by default', function () {
    [$setup, $unit] = partyPackage();

    $result = app(ChangeUnitParty::class)($setup['manager'], $unit, 1, []);

    expect($result->isRefused())->toBeFalse()
        ->and($unit->refresh()->adults)->toBe(1)
        ->and(partyNights($unit))->toBe(['700.00', '700.00']);
});

test('a package set to price the guests left lowers the price when a guest drops out', function () {
    [$setup, $unit] = partyPackage();
    $setup['plan']->forceFill(['drop_out_pricing' => PackageDropOutPricing::Reprice])->save();

    app(ChangeUnitParty::class)($setup['manager'], $unit, 1, []);

    expect(partyNights($unit))->toBe(['350.00', '350.00']);
});

test('a package whose nights are all charged cannot take another guest', function () {
    [$setup, $unit] = partyPackage();
    $nights = UnitNight::query()->where('reservation_unit_id', $unit->id)->get();
    $folio = $unit->reservation->folios()->first() ?? Folio::factory()->create(['property_id' => $unit->property_id, 'reservation_id' => $unit->reservation_id]);

    foreach ($nights as $night) {
        FolioLine::factory()->create(['folio_id' => $folio->id, 'idempotency_key' => 'night:'.$night->id]);
    }

    expect(app(ChangeUnitParty::class)($setup['manager'], $unit, 3, [])->refusal)->toBe(PackagePartyPrice::REFUSAL_NIGHTS_CHARGED)
        ->and(partyNights($unit))->toBe(['700.00', '700.00']);
});

test('a child added to an extended package also pays the extra nights at the Extra nights plan', function () {
    [$setup, $unit] = partyPackage();
    $extra = RatePlan::factory()->for($setup['kinabatangan'])->create(['name' => 'Additional night', 'extra_child_amount' => '50.00']);
    $extra->roomTypes()->attach($setup['roomTypes']['kinabatangan']);
    Rate::factory()->create(['rate_plan_id' => $extra->id, 'room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'date' => '2026-10-25', 'amount' => '200.00']);
    PropertyAgeGroup::factory()->create(['property_id' => $setup['kinabatangan']->id, 'min_age' => 4, 'max_age' => 12]);
    UnitNight::factory()->create(['reservation_unit_id' => $unit->id, 'date' => '2026-10-25', 'rate_plan_id' => $extra->id, 'base_amount' => '200.00', 'amount' => '200.00']);
    $unit->update(['departure_date' => '2026-10-26']);
    $setup['plan']->packagePrices()->first()?->childAmounts()->create(['property_age_group_id' => PropertyAgeGroup::query()->where('property_id', $setup['kinabatangan']->id)->value('id'), 'amount' => '300.00']);

    $result = app(ChangeUnitParty::class)($setup['manager'], $unit, 2, [8]);

    expect($result->refusal)->toBeNull()
        ->and(UnitNight::query()->where('reservation_unit_id', $unit->id)->orderBy('date')->pluck('amount')->all())->toBe(['850.00', '850.00', '250.00']);
});
