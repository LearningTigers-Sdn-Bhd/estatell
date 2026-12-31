<?php

use App\Actions\FrontDesk\CancelUnit;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\FrontDesk\ReinstateUnit;
use App\Actions\FrontDesk\StayDatesResult;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Models\RoomRevenuePolicy;
use App\Models\TransactionCode;
use App\Models\UnitExtraBed;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/ExtraBedSetup.php';

/**
 * @param  array<string, mixed>  $setup
 */
function changeExtraBedStay(array $setup, string $arrival, string $departure): StayDatesResult
{
    $result = app(ChangeUnitDates::class)($setup['owner'], $setup['units'][0]->fresh(), CarbonImmutable::parse($arrival), CarbonImmutable::parse($departure));

    expect($result->refusal)->toBeNull();

    return $result;
}

test('a longer stay keeps two beds in the room for the new nights', function () {
    $setup = extraBedSetup();
    $beds = [giveExtraBed($setup), giveExtraBed($setup)];

    changeExtraBedStay($setup, '2026-10-15', '2026-10-20');

    foreach ($beds as $bed) {
        expect($bed->fresh()->ends_on->toDateString())->toBe('2026-10-20')
            ->and(extraBedChargeDates($bed))->toHaveCount(5);
    }
});

test('a longer stay is not refused when no bed is free: the bed keeps its nights', function () {
    $setup = extraBedSetup(quantity: 1, units: 2);
    $bed = giveExtraBed($setup);
    $setup['units'][1]->forceFill(['arrival_date' => '2026-10-18', 'departure_date' => '2026-10-20'])->save();
    giveExtraBed($setup, $setup['units'][1], '2026-10-18', '2026-10-20');

    changeExtraBedStay($setup, '2026-10-15', '2026-10-20');

    expect($bed->fresh()->ends_on->toDateString())->toBe('2026-10-18')
        ->and(extraBedChargeDates($bed))->toBe(['2026-10-15', '2026-10-16', '2026-10-17']);
});

test('a shorter stay shortens the bed, and a moved stay moves it', function () {
    $setup = extraBedSetup();
    $bed = giveExtraBed($setup);

    changeExtraBedStay($setup, '2026-10-15', '2026-10-17');
    expect(extraBedChargeDates($bed))->toBe(['2026-10-15', '2026-10-16']);

    changeExtraBedStay($setup, '2026-10-20', '2026-10-22');
    expect($bed->fresh()->starts_on->toDateString())->toBe('2026-10-20')
        ->and(extraBedChargeDates($bed))->toBe(['2026-10-20', '2026-10-21']);
});

test('a reinstated room gets its bed back only when one is still free', function (bool $taken) {
    $setup = extraBedSetup(quantity: 1, units: 2);
    giveExtraBed($setup);
    TransactionCode::factory()->for($setup['property'])->system(SystemTransactionCode::CancellationRevenue)->create();
    RoomRevenuePolicy::factory()->for($setup['property'])->fixed('0.00')->forCode(SystemTransactionCode::CancellationRevenue, PolicyScope::FirstNight)->create();
    expect(app(CancelUnit::class)($setup['owner'], $setup['units'][0])->refusal)->toBeNull();

    if ($taken) {
        giveExtraBed($setup, $setup['units'][1]);
    }

    $result = app(ReinstateUnit::class)($setup['owner'], $setup['units'][0]->fresh(), 'Back again');

    expect($result->refusal)->toBeNull()
        ->and(UnitExtraBed::query()->where('reservation_unit_id', $setup['units'][0]->id)->count())->toBe($taken ? 0 : 1)
        ->and($setup['units'][0]->addOns()->count())->toBe($taken ? 0 : 3);
})->with(['still free' => false, 'taken' => true]);
