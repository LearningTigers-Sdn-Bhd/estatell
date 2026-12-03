<?php

use App\Enums\CostAllocation;
use App\Models\BusinessDate;
use App\Models\Property;
use App\Services\OwnerStatements\OwnerStatementRows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

function statementPageQueries(Property $property): int
{
    $rows = app(OwnerStatementRows::class);
    $month = CarbonImmutable::parse('2026-05-01');
    $businessDate = CarbonImmutable::parse('2026-06-03');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $rows->rows($property, $month, $businessDate, $rows->owners($property, $month));
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

function addOwnersWithBookings(Property $property, int $count, int $from = 1): void
{
    for ($number = $from; $number < $from + $count; $number++) {
        $owner = makeUnitOwner($property);
        bookRoomNights(makeOwnedRoom($property, $owner, 'Q-'.$number, '2026-01-01'), '2026-05-02', '2026-05-06');
    }
}

test('the cost of the month is read once however many owners the statement page lists', function () {
    $property = statementProperty();
    BusinessDate::factory()->for($property)->create(['date' => '2026-06-03']);
    makePropertyCost($property, ['starts_on' => '2026-05-10']);
    makePropertyCost($property, ['starts_on' => '2026-01-01', 'recurrence' => 'monthly', 'allocation' => CostAllocation::ByNights]);

    addOwnersWithBookings($property, 2);
    $small = statementPageQueries($property);
    addOwnersWithBookings($property, 8, 3);
    $large = statementPageQueries($property);

    // Each extra owner adds a few queries of their own. The property-wide costs, pools and nights are not among them.
    expect(($large - $small) / 8)->toBeLessThanOrEqual(4);
});
