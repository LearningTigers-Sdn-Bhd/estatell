<?php

use App\Enums\RoomBlockReason;
use App\Enums\SellUnit;
use App\Models\BusinessDate;
use App\Models\RoomBlock;
use App\Models\RoomOwnerContract;
use App\Models\RoomType;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

test('the summary counts nights in each ownership window and gives bookings priority over blocks', function () {
    $property = unitOwnerProperty();
    BusinessDate::factory()->for($property)->create();
    $unitOwner = makeUnitOwner($property);
    $nextUnitOwner = makeUnitOwner($property);
    $handedOver = makeOwnedRoom($property, $unitOwner, '101', '2026-10-01', '2026-10-14');
    RoomOwnerContract::factory()->for($property)->for($handedOver)->for($nextUnitOwner)->create(['starts_on' => '2026-10-15']);
    $secondRoom = makeOwnedRoom($property, $unitOwner, '102', '2026-10-20', '2026-11-02');
    $otherRoom = makeOwnedRoom($property, $nextUnitOwner, '103');
    bookRoomNights($handedOver, '2026-10-12', '2026-10-17');
    bookRoomNights($secondRoom, '2026-10-21', '2026-10-24');
    bookRoomNights($otherRoom, '2026-10-21', '2026-10-25');
    bookRoomNights($secondRoom, '2026-10-26', '2026-10-27', ['status' => 'cancelled']);
    bookRoomNights($secondRoom, '2026-10-27', '2026-10-28', ['status' => 'no_show']);

    $convertedRoom = makeOwnedRoom($property, $unitOwner, '104');
    bookRoomNights($convertedRoom, '2026-10-01', '2026-10-03');
    $bedType = RoomType::factory()->for($property)->create(['sell_unit' => SellUnit::Bed]);
    $convertedRoom->update(['room_type_id' => $bedType->id]);

    RoomBlock::factory()->for($handedOver)->create(['starts_on' => '2026-10-11', 'ends_on' => '2026-10-16']);
    RoomBlock::factory()->for($handedOver)->create(['starts_on' => '2026-10-10', 'ends_on' => '2026-10-12']);
    RoomBlock::factory()->for($secondRoom)->create([
        'reason' => RoomBlockReason::OwnerUse,
        'starts_on' => '2026-10-23',
        'ends_on' => '2026-10-25',
    ]);
    RoomBlock::factory()->for($secondRoom)->completed()->create(['starts_on' => '2026-10-26', 'ends_on' => '2026-10-29']);

    actingAs(unitOwnerLogin($unitOwner));

    get(route('owner.summary', $property))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('owner/summary')
            ->where('propertyCode', $property->code)
            ->where('year', 2026)
            ->where('currentMonth', '2026-10')
            ->has('months', 12)
            ->where('months.8', [
                'month' => '2026-09',
                'nightsOwned' => 0,
                'nightsBlocked' => 0,
                'nightsBooked' => 0,
                'occupancyPercent' => null,
            ])
            ->where('months.9', [
                'month' => '2026-10',
                'nightsOwned' => 26,
                'nightsBlocked' => 4,
                'nightsBooked' => 6,
                'occupancyPercent' => 27,
            ])
            ->where('months.10.nightsOwned', 2)
            ->where('bookedSoFarLabel', 'Booked so far'));
});

test('an entirely blocked month has no occupancy percent', function () {
    $property = unitOwnerProperty();
    BusinessDate::factory()->for($property)->create();
    $unitOwner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $unitOwner, '101', '2026-10-30', '2026-10-31');
    RoomBlock::factory()->for($room)->create(['starts_on' => '2026-10-30', 'ends_on' => '2026-11-03']);

    actingAs(unitOwnerLogin($unitOwner));

    get(route('owner.summary', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->where('months.9.nightsOwned', 2)
            ->where('months.9.nightsBlocked', 2)
            ->where('months.9.occupancyPercent', null));
});

test('the summary defaults to the business year and accepts both ends of its year range', function () {
    $property = unitOwnerProperty();
    BusinessDate::factory()->for($property)->auditing()->create(['date' => '2025-12-31']);
    actingAs(unitOwnerLogin(makeUnitOwner($property)));

    get(route('owner.summary', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->where('year', 2025)
            ->where('years', [2023, 2024, 2025, 2026])
            ->where('currentMonth', '2025-12'));

    foreach ([2023, 2026] as $year) {
        get(route('owner.summary', ['property' => $property, 'year' => $year]))
            ->assertInertia(fn (Assert $page) => $page->where('months.0.month', $year.'-01'));
    }
});

test('the summary returns 404 for a malformed or out-of-range year', function (string|array $year) {
    $property = unitOwnerProperty();
    BusinessDate::factory()->for($property)->create();
    actingAs(unitOwnerLogin(makeUnitOwner($property)));

    get(route('owner.summary', ['property' => $property, 'year' => $year]))
        ->assertNotFound();
})->with(['2023', '2028', '26', '2026.0', '', [['2026']]]);

test('the summary returns 404 at a different property', function () {
    $property = unitOwnerProperty();
    $otherProperty = unitOwnerProperty();

    actingAs(unitOwnerLogin(makeUnitOwner($property)));

    get(route('owner.summary', $otherProperty))
        ->assertNotFound();
});

test('summary query count stays flat as units and bookings grow', function () {
    $property = unitOwnerProperty();
    BusinessDate::factory()->for($property)->create();
    $unitOwner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $unitOwner, '101');
    bookRoomNights($room, '2026-10-14', '2026-10-15');
    actingAs(unitOwnerLogin($unitOwner));
    $url = route('owner.summary', $property);
    $count = function () use ($url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            get($url)->assertOk();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    };

    $count();
    $before = $count();

    foreach (range(102, 105) as $number) {
        $room = makeOwnedRoom($property, $unitOwner, (string) $number);
        bookRoomNights($room, '2026-10-14', '2026-10-17');
        RoomBlock::factory()->for($room)->create();
    }

    expect($count())->toBe($before);
});
