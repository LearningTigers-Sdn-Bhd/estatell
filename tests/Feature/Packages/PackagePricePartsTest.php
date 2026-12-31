<?php

use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Reservations\ChangeNightPrice;
use App\Actions\Reservations\ChangeUnitParty;
use App\Enums\AgeBandPricing;
use App\Enums\ChargingUnit;
use App\Enums\PackageUnit;
use App\Enums\RateDerivation;
use App\Models\ChargeItem;
use App\Models\PackagePrice;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RatePlanChildPrice;
use App\Models\RatePlanInclusion;
use App\Models\RatePlanPart;
use App\Models\Tax;
use App\Models\UnitNight;
use App\Services\Packages\PlannedPartsUpdate;
use App\Services\Packages\PricePartsUpdatePlan;
use App\Services\Rates\RateQuote;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/PackageSetup.php';
require_once __DIR__.'/../Support/PricePartsSetup.php';

test('a sheet with other tours is taxed only on the hotel part, to the cent', function () {
    $setup = pricePartsSetup();

    $charged = postPriceParts($setup, bookPriceParts($setup));

    expect($charged)->toBe(['room' => '1062.00', 'parts' => ['Other tours' => '2644.04'], 'tax' => '84.96', 'total' => '3791.00']);
});

test('a package with no parts is taxed in full, as before', function () {
    $setup = pricePartsSetup();
    $setup['part']->delete();

    expect(postPriceParts($setup, bookPriceParts($setup)))->toBe(['room' => '3706.04', 'parts' => [], 'tax' => '296.48', 'total' => '4002.52']);
});

test('charging a night twice posts its parts once', function () {
    $setup = pricePartsSetup();
    $unit = bookPriceParts($setup);
    postPriceParts($setup, $unit);

    expect(postPriceParts($setup, $unit)['total'])->toBe('3791.00');
});

test('two parts follow the taxes of their own items', function () {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '300.00');
    $park = ChargeItem::factory()->for($setup['property'])->create();
    Tax::factory()->for($setup['property'])->create(['rate' => '6.00', 'is_inclusive' => false])->applicableTransactionCodes()->attach($park->transaction_code_id);
    $part = RatePlanPart::factory()->for($setup['plan'])->create(['charge_item_id' => $park->id, 'name' => 'Park fees', 'position' => 1]);
    $setup['price']->partAmounts()->create(['rate_plan_part_id' => $part->id, 'amount' => '100.00']);

    // 2 adults: own part 1,200.00 at 8% = 96.00, park 200.00 at 6% = 12.00, tours 600.00 with no tax.
    expect(postPriceParts($setup, bookPriceParts($setup)))
        ->toBe(['room' => '1200.00', 'parts' => ['Other tours' => '600.00', 'Park fees' => '200.00'], 'tax' => '108.00', 'total' => '2108.00']);
});

test('a price that includes tax takes the tax out of the hotel part only', function () {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '460.00', inclusive: true);

    // Own part 1,080.00 holds 80.00 of tax.
    expect(postPriceParts($setup, bookPriceParts($setup)))
        ->toBe(['room' => '1000.00', 'parts' => ['Other tours' => '920.00'], 'tax' => '80.00', 'total' => '2000.00']);
});

test('the parts of a stay of several nights add up to the sheet', function () {
    $setup = pricePartsSetup(nights: 3, amount: '1000.00', partAmount: '333.35');

    $unit = bookPriceParts($setup);
    $charged = postPriceParts($setup, $unit);

    expect(array_column(bookedParts($unit), 0))->toBe(['222.24', '222.23', '222.23'])
        ->and($charged['parts'])->toBe(['Other tours' => '666.70'])
        ->and($charged['room'])->toBe('1333.30');
});

test('a child takes the part typed for the age group, a percent of the adult part, or nothing', function (?string $typed, AgeBandPricing $pricing, ?string $value, string $expected) {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '400.00');
    $child = PropertyAgeGroup::factory()->for($setup['property'])->create(['min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->for($setup['plan'])->for($child, 'ageGroup')->create(['pricing' => $pricing, 'value' => $value]);

    if ($typed !== null) {
        $setup['price']->partAmounts()->create(['rate_plan_part_id' => $setup['part']->id, 'property_age_group_id' => $child->id, 'amount' => $typed]);
    }

    expect(quotedParts(quotePriceParts($setup, childAges: [8])))->toBe(['Other tours' => $expected]);
})->with([
    'typed' => ['250.00', AgeBandPricing::Percent, '50.00', '1050.00'],
    'percent of the adult' => [null, AgeBandPricing::Percent, '50.00', '1000.00'],
    'fixed with nothing typed' => [null, AgeBandPricing::Fixed, '700.00', '800.00'],
    'free' => [null, AgeBandPricing::Free, null, '800.00'],
]);

test('each pax tier has its own parts', function () {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '400.00');
    $setup['price']->update(['max_pax' => 2]);
    $tier = PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $setup['roomType']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-12-31', 'min_pax' => 3, 'max_pax' => 5, 'amount' => '900.00']);
    $tier->partAmounts()->create(['rate_plan_part_id' => $setup['part']->id, 'amount' => '250.00']);

    expect(quotedParts(quotePriceParts($setup, 2)))->toBe(['Other tours' => '800.00'])
        ->and(quotedParts(quotePriceParts($setup, 3)))->toBe(['Other tours' => '750.00']);
});

test('the single supplement adds its own part', function (array $plan, string $expected) {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '400.00');
    $setup['plan']->update($plan);
    $setup['part']->update(['single_supplement_amount' => '50.00']);

    expect(quotedParts(quotePriceParts($setup, 1)))->toBe(['Other tours' => $expected]);
})->with([
    'flat' => [['single_supplement' => '200.00'], '450.00'],
    'percent of the adult price' => [['single_supplement_percent' => '30.00'], '520.00'],
]);

test('a package charged per room takes the part once for the room', function () {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '400.00', unit: PackageUnit::PerRoom);
    $setup['plan']->update(['extra_adult_amount' => '100.00']);

    $quote = quotePriceParts($setup, 3);

    expect((string) $quote->total->getAmount())->toBe('1100.00')->and(quotedParts($quote))->toBe(['Other tours' => '400.00']);
});

test('a dorm bed takes the part of one guest', function () {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '400.00', bed: true);

    expect(quotedParts(quotePriceParts($setup, 1)))->toBe(['Other tours' => '400.00']);
});

test('a package that follows another scales the parts with its percent', function () {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '400.00');
    $agent = RatePlan::factory()->for($setup['property'])->package(nights: 1)->create(['parent_rate_plan_id' => $setup['plan']->id, 'derivation' => RateDerivation::Percent, 'derivation_value' => '-10.00']);
    $agent->roomTypes()->attach($setup['roomType']);

    $quote = quotePriceParts($setup, plan: $agent);

    expect((string) $quote->total->getAmount())->toBe('1800.00')->and(quotedParts($quote))->toBe(['Other tours' => '720.00']);
});

test('inclusions are taken first and the parts from what is left', function () {
    $setup = pricePartsSetup(nights: 2, amount: '500.00', partAmount: '200.00');
    RatePlanInclusion::factory()->for($setup['plan'])->create(['charging_unit' => ChargingUnit::PerGuest, 'allocated_amount' => '300.00', 'charge_item_id' => ChargeItem::factory()->for($setup['property'])->create(['name' => 'Diving'])->id]);

    // 1,000.00: diving 600.00 on the first night, tours 400.00, so nothing is left for the room.
    $charged = postPriceParts($setup, bookPriceParts($setup));

    expect($charged['parts'])->toEqual(['Diving' => '600.00', 'Other tours' => '400.00'])->and($charged['room'])->toBe('0.00');
});

test('parts and inclusions above the price are refused', function () {
    $setup = pricePartsSetup(amount: '500.00', partAmount: '300.00');
    RatePlanInclusion::factory()->for($setup['plan'])->create(['charging_unit' => ChargingUnit::PerGuest, 'allocated_amount' => '250.00']);

    expect(quotePriceParts($setup)->refusal)->toBe(RateQuote::REFUSAL_PACKAGE_BELOW_PARTS);
});

test('a price agreed at booking and a price changed later keep the proportion', function () {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '400.00');
    $unit = bookPriceParts($setup, overrideTotal: '1500.00');

    expect(postPriceParts($setup, $unit))->toBe(['room' => '900.00', 'parts' => ['Other tours' => '600.00'], 'tax' => '72.00', 'total' => '1572.00']);

    expect(app(ChangeNightPrice::class)($setup['owner'], $unit, $unit->nights()->get()->all(), '1000.00', 'Goodwill')->refusal)->toBeNull();
    $charged = chargedPriceParts($setup, $unit);

    expect($charged)->toBe(['room' => '600.00', 'parts' => ['Other tours' => '400.00'], 'tax' => '48.00', 'total' => '1048.00']);
});

test('editing or removing a part never changes a booking', function () {
    $setup = pricePartsSetup();
    $unit = bookPriceParts($setup);
    $setup['price']->partAmounts()->update(['amount' => '1.00']);
    $setup['part']->delete();

    expect(postPriceParts($setup, $unit)['tax'])->toBe('84.96');
});

test('moving a booking carries its parts to the new dates', function () {
    $setup = pricePartsSetup(nights: 2, amount: '1000.00', partAmount: '400.00');
    $unit = bookPriceParts($setup, arrival: '2026-10-20');
    $before = bookedParts($unit);

    expect(app(ChangeUnitDates::class)($setup['owner'], $unit, CarbonImmutable::parse('2026-10-21'), CarbonImmutable::parse('2026-10-23'))->refusal)->toBeNull()
        ->and($before)->toBe([['400.00', '1000.00'], ['400.00', '1000.00']])
        ->and(bookedParts($unit))->toBe($before)
        ->and(UnitNight::query()->where('reservation_unit_id', $unit->id)->min('date'))->toStartWith('2026-10-21');
});

test('a guest added takes the parts of the new pax tier', function () {
    $setup = pricePartsSetup(nights: 2, amount: '1000.00', partAmount: '400.00');
    $setup['price']->update(['max_pax' => 2]);
    $tier = PackagePrice::factory()->for($setup['plan'])->create(['room_type_id' => $setup['roomType']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-12-31', 'min_pax' => 3, 'amount' => '900.00']);
    $tier->partAmounts()->create(['rate_plan_part_id' => $setup['part']->id, 'amount' => '300.00']);
    $unit = bookPriceParts($setup, arrival: '2026-10-20');

    expect(app(ChangeUnitParty::class)($setup['owner'], $unit, 3, [])->refusal)->toBeNull()
        ->and((string) BigDecimal::sum(...$unit->nights()->pluck('amount')))->toBe('2700.00')
        ->and((string) BigDecimal::sum(...array_column(bookedParts($unit), 0)))->toBe('900.00');
});

test('a booking made before the parts stays taxed in full when a guest is added', function () {
    $setup = pricePartsSetup(amount: '1000.00', partAmount: '400.00');
    $unit = bookPriceParts($setup, arrival: '2026-10-20');
    $unit->nights()->get()->each(fn (UnitNight $night) => $night->priceParts()->delete());

    app(ChangeUnitParty::class)($setup['owner'], $unit, 3, []);

    expect(bookedParts($unit))->toBe([]);
});

test('a cross-property package keeps the parts of the whole package on its own stay', function () {
    $setup = packageBookingSetup();
    $item = ChargeItem::factory()->for($setup['kinabatangan'])->create();
    $part = RatePlanPart::factory()->for($setup['plan'])->create(['charge_item_id' => $item->id]);
    $setup['plan']->packagePrices()->sole()->partAmounts()->create(['rate_plan_part_id' => $part->id, 'amount' => '250.00']);

    // The package is 4 nights at 700.00 a guest; the seller's stay has 2 of them and the whole price.
    $result = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup));

    expect($result->isRefused())->toBeFalse()
        ->and(bookedParts($result->seller->units()->sole()))->toBe([['250.00', '700.00'], ['250.00', '700.00']])
        ->and(bookedParts($result->partners[0]->units()->sole()))->toBe([]);
});

test('meals on fewer nights than the package has never change what a part takes', function () {
    $setup = packageBookingSetup();
    $part = RatePlanPart::factory()->for($setup['plan'])->create(['charge_item_id' => ChargeItem::factory()->for($setup['kinabatangan'])->create()->id]);
    $setup['plan']->packagePrices()->sole()->partAmounts()->create(['rate_plan_part_id' => $part->id, 'amount' => '250.00']);
    RatePlanInclusion::factory()->for($setup['plan'])->create(['charging_unit' => ChargingUnit::PerGuestNight, 'allocated_amount' => '50.00', 'charge_item_id' => ChargeItem::factory()->for($setup['kinabatangan'])->create()->id]);

    // The package is 4 nights, so 400.00 of meals; the seller's 2 nights have 200.00. The part stays 250.00 a guest.
    $seller = app(CreatePackageBooking::class)($setup['manager'], $setup['kinabatangan'], packageBookingData($setup))->seller;

    expect(bookedParts($seller->units()->sole()))->toBe([['250.00', '600.00'], ['250.00', '600.00']])
        ->and(collect(app(PricePartsUpdatePlan::class)->for($setup['kinabatangan'], $seller))->every(fn (PlannedPartsUpdate $update): bool => ! $update->changes()))->toBeTrue();
});
