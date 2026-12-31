<?php

require_once __DIR__.'/../Support/DayUseSetup.php';
require_once __DIR__.'/../Support/TaxWaiverSetup.php';

use App\Actions\Catalogues\UpdateDayUseTaxes;
use App\Actions\Folio\ApplyDiscount;
use App\Actions\Folio\RemoveDiscount;
use App\Actions\Folio\RemoveLineTax;
use App\Actions\Folio\ReverseLine;
use App\Actions\Folio\SplitLine;
use App\Actions\Folio\TransferLines;
use App\Actions\Folio\WaiveUnitTax;
use App\Actions\Reservations\ChangeNightPrice;
use App\Data\Folio\SplitPartData;
use App\Enums\ChargingUnit;
use App\Enums\InclusionStart;
use App\Enums\TaxRateType;
use App\Enums\TaxWaiverReason;
use App\Enums\TransactionKind;
use App\Models\ChargeItem;
use App\Models\Discount;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\RatePlanInclusion;
use App\Models\ReservationUnit;
use App\Models\Tax;
use App\Models\UnitNight;
use App\Services\Folio\DiscountQuote;
use App\Services\Folio\StayAmount;
use App\Services\Folio\UnitStayAmounts;
use App\Services\Folio\UnitStayAmountsQuote;
use App\Services\NightAudit\CurrentBusinessDate;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function unitStayAmounts(array $setup): UnitStayAmounts
{
    return app(UnitStayAmountsQuote::class)->for($setup['property']->refresh(), ReservationUnit::query()->findOrFail($setup['unit']->id));
}

/**
 * @return list<array{0: string, 1: string|null}> Each night in date order, then the total.
 */
function unitStayAmountRows(UnitStayAmounts $amounts): array
{
    return array_map(fn (StayAmount $amount): array => [$amount->excluding, $amount->including], [...array_values($amounts->nights), $amounts->total]);
}

function unitStayFirstNight(array $setup): UnitNight
{
    return $setup['unit']->nights()->orderBy('date')->firstOrFail();
}

function unitStayRoomLine(array $setup): FolioLine
{
    return FolioLine::query()->where('idempotency_key', 'night:'.unitStayFirstNight($setup)->id)->sole();
}

test('a night has its percentage tax and never the flat one, before and after it is charged', function () {
    $setup = wtSetup();
    UnitNight::query()->update(['base_amount' => '239.84', 'amount' => '239.84']);
    $expected = [['239.84', '259.03'], ['239.84', '259.03'], ['479.68', '518.06']];

    $scheduled = unitStayAmounts($setup);
    wtPostNight($setup, '2026-10-12');

    expect(unitStayAmountRows($scheduled))->toBe($expected)
        ->and($scheduled->columns->hasTax)->toBeTrue()
        ->and($scheduled->columns->code)->toBe('SST')
        ->and(unitStayAmountRows(unitStayAmounts($setup)))->toBe($expected);
});

test('a tax included in the price is taken out of the amount without tax', function () {
    $setup = wtSetup();
    $setup['sst']->update(['is_inclusive' => true]);
    UnitNight::query()->update(['base_amount' => '108.00', 'amount' => '108.00']);

    $scheduled = unitStayAmounts($setup);
    wtPostNight($setup, '2026-10-12');

    expect(unitStayAmountRows($scheduled)[0])->toBe(['100.00', '108.00'])
        ->and(unitStayAmountRows(unitStayAmounts($setup))[0])->toBe(['100.00', '108.00']);
});

test('the discounts are off and an inclusion adds its own tax only', function () {
    $setup = wtSetup();
    RatePlanInclusion::factory()->create(['rate_plan_id' => $setup['unit']->rate_plan_id, 'charging_unit' => ChargingUnit::PerGuestNight, 'allocated_amount' => '25.00', 'starts_on' => InclusionStart::ArrivalDay]);
    $discount = Discount::factory()->create(['property_id' => $setup['property']->id, 'value' => '10.00']);
    $setup['unit']->forceFill(['discount_id' => $discount->id])->save();

    $scheduled = unitStayAmounts($setup);
    wtPostNight($setup, '2026-10-12');

    // Room 75.00 less 10% is 67.50, with 5.40 tax. The untaxed inclusion adds 25.00.
    expect(unitStayAmountRows($scheduled)[0])->toBe(['92.50', '97.90'])
        ->and(unitStayAmountRows(unitStayAmounts($setup))[0])->toBe(['92.50', '97.90']);
});

test('a corrected night shows the new price, not the sum of both', function () {
    $setup = wtSetup();
    wtPostNight($setup, '2026-10-12');

    app(ChangeNightPrice::class)($setup['user'], $setup['unit'], [unitStayFirstNight($setup)], '200.00', 'Agreed rate');

    expect(unitStayAmountRows(unitStayAmounts($setup))[0])->toBe(['200.00', '216.00']);
});

test('a charge moved to another folio still counts once', function () {
    $setup = wtSetup();
    wtPostNight($setup, '2026-10-12');
    $target = Folio::factory()->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['reservation']->id, 'reservation_unit_id' => null, 'type' => 'master']);

    expect(app(TransferLines::class)($setup['user'], [unitStayRoomLine($setup)], $target)->isRefused())->toBeFalse()
        ->and(unitStayAmountRows(unitStayAmounts($setup))[0])->toBe(['100.00', '108.00']);
});

test('a charge split in two parts still counts once', function () {
    $setup = wtSetup();
    wtPostNight($setup, '2026-10-12');
    $line = unitStayRoomLine($setup);
    $parts = [new SplitPartData($line->folio_id, '40.00'), new SplitPartData($line->folio_id, '60.00')];

    expect(app(SplitLine::class)($setup['user'], $line, $parts, 'Two payers', 'split-night')->isRefused())->toBeFalse()
        ->and(unitStayAmountRows(unitStayAmounts($setup))[0])->toBe(['100.00', '108.00']);
});

test('a night reversed by hand shows nothing left', function () {
    $setup = wtSetup();
    wtPostNight($setup, '2026-10-12');

    expect(app(ReverseLine::class)($setup['user'], unitStayRoomLine($setup))->isRefused())->toBeFalse()
        ->and(unitStayAmountRows(unitStayAmounts($setup))[0])->toBe(['0.00', '0.00']);
});

test('a discount given on the folio later lowers both amounts until it is removed', function () {
    $setup = wtSetup();
    wtPostNight($setup, '2026-10-12');
    $discount = Discount::factory()->create(['property_id' => $setup['property']->id, 'value' => '10.00']);
    $folio = unitStayRoomLine($setup)->folio;
    $quote = app(DiscountQuote::class)->quote($folio, $discount, app(CurrentBusinessDate::class)->date($setup['property']), null);

    expect(app(ApplyDiscount::class)($setup['user'], $folio, $discount, null, $quote->fingerprint)->isRefused())->toBeFalse()
        ->and(unitStayAmountRows(unitStayAmounts($setup))[0])->toBe(['90.00', '97.20']);

    $discountLine = FolioLine::query()->where('kind', TransactionKind::Adjustment)->sole();

    expect(app(RemoveDiscount::class)($setup['user'], $discountLine)->isRefused())->toBeFalse()
        ->and(unitStayAmountRows(unitStayAmounts($setup))[0])->toBe(['100.00', '108.00']);
});

test('a tax line removed on its own leaves the amount with tax', function () {
    $setup = wtSetup();
    wtPostNight($setup, '2026-10-12');
    $taxLine = FolioLine::query()->where('transaction_code_id', $setup['sst']->transaction_code_id)->sole();

    expect(app(RemoveLineTax::class)($setup['user'], unitStayRoomLine($setup), [$taxLine->id], 'Exempt', 'remove-sst')->isRefused())->toBeFalse()
        ->and(unitStayAmountRows(unitStayAmounts($setup)))->toBe([['100.00', '100.00'], ['100.00', '108.00'], ['200.00', '208.00']]);
});

test('a waived tax is left out of charged and scheduled nights', function () {
    $setup = wtSetup();
    $setup['sst']->update(['can_be_waived' => true]);
    wtPostNight($setup, '2026-10-12');

    expect(app(WaiveUnitTax::class)($setup['user'], $setup['unit'], [$setup['sst']->id], TaxWaiverReason::cases()[0], 'Agent', 'REF-1')->isRefused())->toBeFalse()
        ->and(unitStayAmountRows(unitStayAmounts($setup)))->toBe([['100.00', '100.00'], ['100.00', '100.00'], ['200.00', '200.00']]);
});

test('without a nationality only the foreign-guest taxes are left out', function () {
    $setup = wtSetup();
    $setup['tourism']->update(['foreign_guests_only' => true]);
    $setup['reservation']->booker->forceFill(['nationality_code' => null])->save();

    expect(unitStayAmountRows(unitStayAmounts($setup))[0])->toBe(['100.00', '108.00']);
});

test('a percentage tax for foreign guests names the columns only for a foreign guest', function (string $nationality, bool $sstEnabled, bool $hasTax, ?string $code, string $including) {
    $setup = wtSetup();
    $setup['sst']->update(['enabled' => $sstEnabled]);
    $levy = Tax::factory()->for($setup['property'])->create(['rate' => '5.00', 'rate_type' => TaxRateType::Percent, 'code' => 'LEVY', 'foreign_guests_only' => true]);
    $levy->applicableTransactionCodes()->attach($setup['sst']->applicableTransactionCodes()->sole());
    $setup['reservation']->booker->forceFill(['nationality_code' => $nationality])->save();

    $amounts = unitStayAmounts($setup);

    expect($amounts->columns->hasTax)->toBe($hasTax)
        ->and($amounts->columns->code)->toBe($code)
        ->and(unitStayAmountRows($amounts)[0])->toBe(['100.00', $including]);
})->with([
    'local guest, with SST' => ['MY', true, true, 'SST', '108.00'],
    'local guest, no other tax' => ['MY', false, false, null, '100.00'],
    'foreign guest, with SST' => ['DE', true, true, null, '113.00'],
    'foreign guest, no other tax' => ['DE', false, true, 'LEVY', '105.00'],
]);

test('a property with only a flat tax has no tax columns', function () {
    $setup = wtSetup();
    $setup['sst']->update(['enabled' => false]);

    $amounts = unitStayAmounts($setup);

    expect($amounts->columns->hasTax)->toBeFalse()
        ->and(unitStayAmountRows($amounts)[0])->toBe(['100.00', '100.00']);
});

test('a night that cannot be quoted keeps its price and has no amount with tax', function () {
    $setup = wtSetup();
    RatePlanInclusion::factory()->create(['rate_plan_id' => $setup['unit']->rate_plan_id, 'charging_unit' => ChargingUnit::PerGuestNight, 'allocated_amount' => '150.00', 'starts_on' => InclusionStart::ArrivalDay]);

    expect(unitStayAmountRows(unitStayAmounts($setup)))->toBe([['100.00', null], ['100.00', null], ['200.00', null]]);
});

test('a day use unit has a total with the taxes of its own code', function () {
    $setup = dayUseHttpSetup();
    seedDayUseCodes($setup['property']);
    $setup['property']->taxes()->update(['enabled' => true]);
    app(UpdateDayUseTaxes::class)($setup['property'], $setup['user'], [$setup['property']->taxes()->where('code', 'SST')->sole()->id]);
    $unit = createDayUseReservation($setup, [dayUseLine($setup)])->reservation->units()->sole();

    $amounts = unitStayAmounts([...$setup, 'unit' => $unit]);

    expect($amounts->nights)->toBe([])
        ->and(unitStayAmountRows($amounts))->toBe([['100.00', '108.00']])
        ->and($amounts->columns->code)->toBe('SST');
});

test('a day use unit with an entered price ignores the inclusions of its per-night plan', function () {
    $setup = dayUseHttpSetup();
    seedDayUseCodes($setup['property']);
    $setup['property']->taxes()->update(['enabled' => true]);
    app(UpdateDayUseTaxes::class)($setup['property'], $setup['user'], []);
    $breakfast = ChargeItem::factory()->create(['property_id' => $setup['property']->id]);
    $setup['property']->taxes()->where('code', 'SST')->sole()->applicableTransactionCodes()->attach($breakfast->transaction_code_id);
    RatePlanInclusion::factory()->create(['rate_plan_id' => $setup['basic']->id, 'charge_item_id' => $breakfast->id]);
    $unit = createDayUseReservation($setup, [dayUseLine($setup, ['ratePlanId' => $setup['basic']->id, 'overrideTotal' => '80.00'])])->reservation->units()->sole();

    $amounts = unitStayAmounts([...$setup, 'unit' => $unit]);

    expect($amounts->columns->hasTax)->toBeFalse()
        ->and(unitStayAmountRows($amounts))->toBe([['80.00', '80.00']]);
});

test('more nights run no more queries', function () {
    $setup = wtSetup();
    wtPostNight($setup, '2026-10-12');
    $count = function () use ($setup): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        unitStayAmounts($setup);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $before = $count();

    foreach (range(14, 20) as $day) {
        UnitNight::factory()->create(['reservation_unit_id' => $setup['unit']->id, 'rate_plan_id' => $setup['unit']->rate_plan_id, 'date' => "2026-10-{$day}"]);
    }

    wtPostNight($setup, '2026-10-13');

    expect($count())->toBe($before);
});

test('the units tab sends the amounts with the headings of the tax', function () {
    $setup = wtSetup();

    $this->actingAs($setup['user'])
        ->get(route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('unit.taxAmounts', ['excludingLabel' => 'Excl. SST', 'includingLabel' => 'Incl. SST', 'excluding' => '200.00', 'including' => '216.00'])
            ->where('unit.nights.0.excluding', '100.00')
            ->where('unit.nights.0.including', '108.00')
            ->where('unit.total', '200.00'));
});

test('the units tab keeps one amount without a percentage tax', function () {
    $setup = wtSetup();
    $setup['sst']->update(['enabled' => false]);

    $this->actingAs($setup['user'])
        ->get(route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('unit.taxAmounts', null)
            ->where('unit.nights.0.excluding', null)
            ->where('unit.nights.0.amount', '100.00'));
});
