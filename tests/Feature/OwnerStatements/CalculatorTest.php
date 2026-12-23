<?php

use App\Enums\CostAllocation;
use App\Enums\CostRecurrence;
use App\Enums\OwnerRevenueBase;
use App\Enums\PropertyCostCategory;
use App\Enums\SellUnit;
use App\Models\OwnerStatement;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomOwnerContract;
use App\Models\RoomType;
use App\Models\UnitOwner;
use App\Services\OwnerStatements\OwnerStatementCalculator;
use App\Services\OwnerStatements\OwnerStatementFigures;
use App\Services\OwnerStatements\StatementBreakdown;
use App\Services\UnitOwners\UnitOwnerScope;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

function calculatorStatement(UnitOwner $owner, string $month = '2027-05-01'): OwnerStatementFigures
{
    return app(OwnerStatementCalculator::class)->statement(UnitOwnerScope::forOwner($owner), CarbonImmutable::parse($month));
}

function calculatorBookNights(Room $room, string $from, string $to, string $amount): ReservationUnit
{
    $unit = bookRoomNights($room, $from, $to);
    $unit->nights()->update(['amount' => $amount, 'base_amount' => $amount]);

    return $unit;
}

test('the worked example calculates both revenue bases and the 90/10 split', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    for ($number = 2; $number <= 10; $number++) {
        $otherRoom = makeOwnedRoom($property, makeUnitOwner($property), 'A-'.$number);
        bookRoomNights($otherRoom, '2027-05-01', '2027-05-16');
    }

    calculatorBookNights($room, '2027-05-01', '2027-05-11', '200.00');
    $ota = makeOtaSource($property, '15.00');
    calculatorBookNights($room, '2027-05-11', '2027-05-21', '200.00')
        ->reservation()->update(['booking_source_id' => $ota->id]);
    makePropertyCost($property);
    makePropertyCost($property, [
        'name' => 'Utilities',
        'category' => PropertyCostCategory::Utilities->value,
        'amount' => '1550.00',
        'recurrence' => CostRecurrence::Monthly,
        'allocation' => CostAllocation::ByNights,
    ]);

    $beforeOta = calculatorStatement($owner, '2027-05-15');
    $property->settings()->firstOrFail()->update(['owner_revenue_base' => OwnerRevenueBase::AfterOta]);
    $afterOta = calculatorStatement($owner);
    $property->settings()->firstOrFail()->update(['owner_revenue_base' => OwnerRevenueBase::BeforeOta]);
    setOwnerShare($property, $room, '90.00');
    $split = calculatorStatement($owner);

    expect($beforeOta->month->toDateString())->toBe('2027-05-01')
        ->and($beforeOta->revenueBase)->toBe(OwnerRevenueBase::BeforeOta)
        ->and($beforeOta->lines)->toHaveCount(1)
        ->and($beforeOta->lines[0]->nights)->toBe(20)
        ->and($beforeOta->lines[0]->costs)->toBe([
            ['name' => 'Cleaning supplies', 'category' => PropertyCostCategory::Supplies->value, 'amount' => '30.00'],
            ['name' => 'Utilities', 'category' => PropertyCostCategory::Utilities->value, 'amount' => '200.00'],
        ])
        ->and([$beforeOta->revenue, $beforeOta->costs, $beforeOta->net, $beforeOta->ownerAmount, $beforeOta->operatorAmount])
        ->toBe(['4000.00', '230.00', '3770.00', '2639.00', '1131.00'])
        ->and($afterOta->revenueBase)->toBe(OwnerRevenueBase::AfterOta)
        ->and([$afterOta->revenue, $afterOta->costs, $afterOta->net, $afterOta->ownerAmount, $afterOta->operatorAmount])
        ->toBe(['3700.00', '230.00', '3470.00', '2429.00', '1041.00'])
        ->and([$split->ownerAmount, $split->operatorAmount])->toBe(['3393.00', '377.00']);
});

test('OTA commission changes revenue only on the after-OTA base', function (string $commission, string $after) {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    $source = makeOtaSource($property, $commission);
    bookRoomNights($room, '2027-05-01', '2027-05-02')->reservation()->update(['booking_source_id' => $source->id]);

    $beforeOta = calculatorStatement($owner);
    $property->settings()->firstOrFail()->update(['owner_revenue_base' => OwnerRevenueBase::AfterOta]);
    $afterOta = calculatorStatement($owner);

    expect($beforeOta->revenue)->toBe('100.00')
        ->and($afterOta->revenue)->toBe($after)
        ->and($afterOta->lines[0]->nights)->toBe(1);
})->with([
    'zero commission' => ['0.00', '100.00'],
    'fractional commission' => ['15.25', '84.75'],
    'full commission' => ['100.00', '0.00'],
]);

test('after-OTA revenue ignores a stray commission on a non-OTA source', function () {
    $property = statementProperty();
    $property->settings()->firstOrFail()->update(['owner_revenue_base' => OwnerRevenueBase::AfterOta]);
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    $booking = bookRoomNights($room, '2027-05-01', '2027-05-02');
    $sourceId = $booking->reservation()->firstOrFail()->booking_source_id;

    // Shadow only the queried columns so legacy data can be tested without relaxing the real table's CHECK.
    DB::statement('CREATE TEMP TABLE booking_sources ON COMMIT DROP AS SELECT id, property_id, type, ota_commission_percent FROM booking_sources');
    DB::table('booking_sources')->where('id', $sourceId)->update(['ota_commission_percent' => '95.00']);

    expect(calculatorStatement($owner)->revenue)->toBe('100.00');
});

test('a negative net uses the contract share and rounds half away from zero', function (string $share, string $ownerAmount, string $operatorAmount) {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    setOwnerShare($property, $room, $share);
    makePropertyCost($property, ['amount' => '1.00'], [$room]);

    $statement = calculatorStatement($owner);

    expect($statement->net)->toBe('-1.00')
        ->and($statement->lines[0]->sharePercent)->toBe($share)
        ->and($statement->lines[0]->ownerAmount)->toBe($ownerAmount)
        ->and($statement->ownerAmount)->toBe($ownerAmount)
        ->and($statement->operatorAmount)->toBe($operatorAmount);
})->with([
    'fractional share' => ['62.50', '-0.63', '-0.37'],
    'zero share' => ['0.00', '0.00', '-1.00'],
    'full share' => ['100.00', '-1.00', '0.00'],
]);

test('cost pools include active unowned rooms and fall back to equal shares without bookings', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    $unowned = Room::factory()->for($property)->create(['room_type_id' => $room->room_type_id]);
    $archived = Room::factory()->for($property)->archived()->create(['room_type_id' => $room->room_type_id]);
    bookRoomNights($room, '2027-05-01', '2027-05-03');
    bookRoomNights($unowned, '2027-05-01', '2027-05-07');
    bookRoomNights($archived, '2027-05-01', '2027-05-07');

    makePropertyCost($property, ['amount' => '60.00']);
    makePropertyCost($property, [
        'amount' => '80.00',
        'recurrence' => CostRecurrence::Monthly,
        'allocation' => CostAllocation::ByNights,
    ]);
    makePropertyCost($property, ['amount' => '15.00', 'allocation' => CostAllocation::ByNights], [$room]);
    makePropertyCost($property, [], [$unowned]);

    $may = calculatorStatement($owner);
    $june = calculatorStatement($owner, '2027-06-01');

    expect($may->lines)->toHaveCount(1)
        ->and($may->lines[0]->room->id)->toBe($room->id)
        ->and(array_column($may->lines[0]->costs, 'amount'))->toBe(['30.00', '20.00', '15.00'])
        ->and($may->costs)->toBe('65.00')
        ->and($june->costs)->toBe('40.00');
});

test('a handover gives each owner their nights and prorates costs by inclusive ownership days', function () {
    $property = statementProperty();
    $oldOwner = makeUnitOwner($property);
    $newOwner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $oldOwner, 'A-1', '2026-01-01', '2027-05-14');
    RoomOwnerContract::factory()->for($property)->for($room)->for($newOwner)->create(['starts_on' => '2027-05-15']);
    bookRoomNights($room, '2027-05-12', '2027-05-17');
    makePropertyCost($property, ['amount' => '230.00'], [$room]);

    $old = calculatorStatement($oldOwner)->lines[0];
    $new = calculatorStatement($newOwner)->lines[0];

    expect([$old->ownedFrom->toDateString(), $old->ownedTo->toDateString(), $old->nights, $old->revenue, $old->costsTotal])
        ->toBe(['2027-05-01', '2027-05-14', 3, '300.00', '103.87'])
        ->and([$new->ownedFrom->toDateString(), $new->ownedTo->toDateString(), $new->nights, $new->revenue, $new->costsTotal])
        ->toBe(['2027-05-15', '2027-05-31', 2, '200.00', '126.13']);
});

test('separate ownership windows for the same room produce separate lines', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1', '2027-05-01', '2027-05-02');
    RoomOwnerContract::factory()->for($property)->for($room)->for($owner)->create(['starts_on' => '2027-05-05']);
    bookRoomNights($room, '2027-05-02', '2027-05-06');
    makePropertyCost($property, ['amount' => '31.00']);

    $statement = calculatorStatement($owner);

    expect(array_column($statement->lines, 'nights'))->toBe([1, 1])
        ->and(array_column($statement->lines, 'costsTotal'))->toBe(['2.00', '27.00'])
        ->and($statement->lines[0]->ownershipId)->not->toBe($statement->lines[1]->ownershipId);
});

test('cost recurrence includes the first and last month in full and excludes archived costs', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    makeOwnedRoom($property, $owner, 'A-1');
    makePropertyCost($property, ['starts_on' => '2027-05-31', 'amount' => '50.00']);
    makePropertyCost($property, [
        'starts_on' => '2027-05-20',
        'ends_on' => '2027-06-01',
        'amount' => '100.00',
        'recurrence' => CostRecurrence::Monthly,
    ]);
    makePropertyCost($property, ['archived_at' => now()]);

    expect(calculatorStatement($owner, '2027-04-01')->costs)->toBe('0.00')
        ->and(calculatorStatement($owner, '2027-05-01')->costs)->toBe('150.00')
        ->and(calculatorStatement($owner, '2027-06-01')->costs)->toBe('100.00')
        ->and(calculatorStatement($owner, '2027-07-01')->costs)->toBe('0.00');
});

test('only visible assigned room nights and same-property cost rows contribute to a statement', function () {
    $property = statementProperty();
    $property->settings()->firstOrFail()->update(['owner_revenue_base' => OwnerRevenueBase::AfterOta]);
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    $bedRoom = makeOwnedRoom($property, $owner, 'A-2');
    bookRoomNights($bedRoom, '2027-05-01', '2027-05-04');
    $bedType = RoomType::factory()->for($property)->create(['sell_unit' => SellUnit::Bed]);
    $bedRoom->update(['room_type_id' => $bedType->id]);

    $otherProperty = statementProperty();
    $otherRoom = makeOwnedRoom($otherProperty, makeUnitOwner($otherProperty), 'A-1');
    $foreignOta = makeOtaSource($otherProperty, '100.00');
    makePropertyCost($otherProperty);
    bookRoomNights($otherRoom, '2027-05-07', '2027-05-08')->nights()->update(['room_id' => $room->id]);

    bookRoomNights($room, '2027-05-01', '2027-05-02')->reservation()->update(['booking_source_id' => $foreignOta->id]);
    bookRoomNights($room, '2027-05-02', '2027-05-03', ['status' => 'checked_in']);
    bookRoomNights($room, '2027-05-03', '2027-05-04', ['status' => 'checked_out']);
    bookRoomNights($room, '2027-05-04', '2027-05-05', ['status' => 'cancelled']);
    bookRoomNights($room, '2027-05-05', '2027-05-06', ['status' => 'no_show']);
    bookRoomNights($room, '2027-05-06', '2027-05-07')->nights()->update(['room_id' => null]);
    makePropertyCost($property, ['amount' => '40.00'], [$room, $otherRoom]);

    $statement = calculatorStatement($owner);

    expect($statement->lines)->toHaveCount(1)
        ->and($statement->lines[0]->nights)->toBe(3)
        ->and($statement->revenue)->toBe('300.00')
        ->and($statement->costs)->toBe('40.00');
});

test('rounding happens once per ownership revenue, per cost line and per owner amount', function () {
    $property = statementProperty();
    $property->settings()->firstOrFail()->update(['owner_revenue_base' => OwnerRevenueBase::AfterOta]);
    $owner = makeUnitOwner($property);
    $source = makeOtaSource($property, '50.00');
    foreach (['A-1', 'A-2'] as $number) {
        $room = makeOwnedRoom($property, $owner, $number);
        setOwnerShare($property, $room, '50.00');
        calculatorBookNights($room, '2027-05-01', '2027-05-03', '0.03')
            ->reservation()->update(['booking_source_id' => $source->id]);
    }
    makePropertyCost($property, ['amount' => '0.01']);
    makePropertyCost($property, ['amount' => '0.01']);

    $statement = calculatorStatement($owner);

    foreach ($statement->lines as $line) {
        expect([$line->revenue, $line->costsTotal, $line->net, $line->ownerAmount])->toBe(['0.03', '0.02', '0.01', '0.01'])
            ->and(array_column($line->costs, 'amount'))->toBe(['0.01', '0.01']);
    }
    foreach (['revenue' => 'revenue', 'costs' => 'costsTotal', 'net' => 'net', 'ownerAmount' => 'ownerAmount'] as $total => $lineField) {
        expect($statement->$total)->toBe((string) BigDecimal::sum(...array_column($statement->lines, $lineField)));
    }
    expect((string) BigDecimal::of($statement->ownerAmount)->plus($statement->operatorAmount))->toBe($statement->net)
        ->and($statement->operatorAmount)->toBe('0.00');
});

test('the forecast uses booked nights, continuing costs and the end of ownership without storing a statement', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1', '2026-10-01', '2026-11-15');
    bookRoomNights($room, '2026-10-12', '2026-10-13', ['status' => 'checked_out']);
    bookRoomNights($room, '2026-10-20', '2026-10-21');
    bookRoomNights($room, '2026-11-14', '2026-11-17');
    bookRoomNights($room, '2026-12-01', '2026-12-02');
    makePropertyCost($property, ['starts_on' => '2026-10-02', 'recurrence' => CostRecurrence::Monthly]);
    makePropertyCost($property, ['starts_on' => '2026-10-02', 'amount' => '50.00']);
    $scope = UnitOwnerScope::forOwner($owner);

    $forecast = app(OwnerStatementCalculator::class)->forecast($scope, now(), 3);

    expect(array_map(fn (OwnerStatementFigures $month): string => $month->month->toDateString(), $forecast))
        ->toBe(['2026-10-01', '2026-11-01', '2026-12-01'])
        ->and(array_column($forecast, 'revenue'))->toBe(['200.00', '200.00', '0.00'])
        ->and(array_column($forecast, 'costs'))->toBe(['350.00', '150.00', '0.00'])
        ->and($forecast[2]->lines)->toBe([])
        ->and(OwnerStatement::query()->where('property_id', $property->id)->exists())->toBeFalse();
});

test('bookings list each reservation with its head count and the revenue of its nights in the month', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    $ota = makeOtaSource($property, '10.00');
    // Arrives in April, so only its four May nights count; the OTA commission applies only after OTA.
    calculatorBookNights($room, '2027-04-28', '2027-05-04', '100.00')->reservation()->update(['booking_source_id' => $ota->id]);
    calculatorBookNights($room, '2027-05-10', '2027-05-12', '50.00')->update(['adults' => 2, 'children' => 1]);

    $calculator = app(OwnerStatementCalculator::class);
    $scope = UnitOwnerScope::forOwner($owner);
    $beforeOta = $calculator->statement($scope, CarbonImmutable::parse('2027-05-01'), withBookings: true);
    $withoutBookings = $calculator->statement($scope, CarbonImmutable::parse('2027-05-01'));
    $property->settings()->firstOrFail()->update(['owner_revenue_base' => OwnerRevenueBase::AfterOta]);
    $afterOta = $calculator->statement($scope, CarbonImmutable::parse('2027-05-01'), withBookings: true);

    expect($beforeOta->lines[0]->bookings)->toBe([
        ['arrival' => '2027-04-28', 'departure' => '2027-05-04', 'guests' => 2, 'amount' => '300.00'],
        ['arrival' => '2027-05-10', 'departure' => '2027-05-12', 'guests' => 3, 'amount' => '100.00'],
    ])
        ->and($afterOta->lines[0]->bookings[0]['amount'])->toBe('270.00')
        ->and($afterOta->lines[0]->bookings[1]['amount'])->toBe('100.00')
        ->and($withoutBookings->lines[0]->bookings)->toBe([]);
});

test('the breakdown lists the usual expense categories at zero and splits costs between owner and host', function () {
    $line = [
        'revenue' => '1000.00', 'costs_total' => '200.00', 'net' => '800.00', 'share_percent' => '62.50', 'owner_amount' => '500.00',
        'costs' => [
            ['name' => 'Wifi', 'category' => 'internet', 'amount' => '120.00'],
            ['name' => 'Fire cover', 'category' => 'insurance', 'amount' => '80.00'],
        ],
    ];

    $expenses = collect(StatementBreakdown::expenses([$line]))->pluck('amount', 'category');

    expect($expenses->keys()->all())->toBe(['cleaning', 'laundry', 'electricity', 'water', 'internet', 'service', 'check_in', 'check_out', 'insurance'])
        ->and($expenses['internet'])->toBe('120.00')->and($expenses['cleaning'])->toBe('0.00')
        ->and(StatementBreakdown::borne([$line]))->toBe(['ownerRevenue' => '625.00', 'ownerCosts' => '125.00', 'hostCosts' => '75.00'])
        ->and(StatementBreakdown::perUnit('500.00', 3))->toBe('166.67');
});
