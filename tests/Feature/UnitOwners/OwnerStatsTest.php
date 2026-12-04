<?php

use App\Models\BusinessDate;
use App\Models\RoomOwnerContract;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\UnitOwners\OwnerDashboardStats;
use App\Services\UnitOwners\UnitOwnerScope;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

test('dashboard arrivals count the first owned night per stay and room within seven business dates', function () {
    $property = unitOwnerProperty();
    BusinessDate::factory()->for($property)->create(['date' => '2026-11-14']);
    $unitOwner = makeUnitOwner($property);
    $otherUnitOwner = makeUnitOwner($property);
    $firstRoom = makeOwnedRoom($property, $unitOwner, '101');
    $secondRoom = makeOwnedRoom($property, $otherUnitOwner, '102', '2026-01-01', '2026-11-13');
    RoomOwnerContract::factory()->for($property)->for($secondRoom)->for($unitOwner)->create(['starts_on' => '2026-11-14']);
    $thirdRoom = makeOwnedRoom($property, $unitOwner, '103');
    $otherRoom = makeOwnedRoom($property, $otherUnitOwner, '104');

    bookRoomNights($firstRoom, '2026-11-13', '2026-11-16');
    bookRoomNights($firstRoom, '2026-11-17', '2026-11-18');
    bookRoomNights($firstRoom, '2026-11-20', '2026-11-21');
    bookRoomNights($firstRoom, '2026-11-21', '2026-11-22');
    bookRoomNights($firstRoom, '2026-11-19', '2026-11-20', ['status' => 'cancelled']);
    $moved = bookRoomNights($secondRoom, '2026-11-12', '2026-11-16');
    $moved->nights()->where('date', '2026-11-15')->update(['room_id' => $thirdRoom->id]);
    bookRoomNights($otherRoom, '2026-11-15', '2026-11-18');

    $today = app(CurrentBusinessDate::class)->date($property);
    expect($today)->not->toBeNull();
    assert($today !== null);
    $stats = app(OwnerDashboardStats::class)->for(UnitOwnerScope::forOwner($unitOwner), $today, true);

    $nights = app(OwnerDashboardStats::class)->nightlyBookings(UnitOwnerScope::forOwner($unitOwner), $today);
    expect($nights)->toHaveCount(30)
        ->and($nights[0])->toBe(['date' => '2026-11-01', 'booked' => 0])
        ->and($nights[14])->toBe(['date' => '2026-11-15', 'booked' => 2])
        ->and($nights[18]['booked'])->toBe(0)
        ->and(array_sum(array_column($nights, 'booked')))->toBe($stats->nightsBookedThisMonth);

    expect($stats->toArray())->toBe([
        'nightsBookedThisMonth' => 8,
        'occupancyPercentThisMonth' => 10,
        'arrivalsNext7Days' => 4,
        'amountThisMonth' => '800.00',
    ]);
});
