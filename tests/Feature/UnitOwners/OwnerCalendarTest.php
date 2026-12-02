<?php

use App\Enums\RoomBlockReason;
use App\Models\BusinessDate;
use App\Models\RoomBlock;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = unitOwnerProperty();
    $this->owner = makeUnitOwner($this->property);
    $this->actingAs(unitOwnerLogin($this->owner));
});

test('the month grid shows all five states and gives booked nights priority over blocks', function () {
    $room = makeOwnedRoom($this->property, $this->owner, 'A101', '2026-10-14', '2026-10-18');
    makeOwnedRoom($this->property, $this->owner, 'B102', '2026-09-01', '2026-09-30');
    bookRoomNights($room, '2026-10-14', '2026-10-15');

    RoomBlock::factory()->for($room)->create([
        'reason' => RoomBlockReason::OwnerUse,
        'starts_on' => '2026-10-13',
        'ends_on' => '2026-10-15',
    ]);
    RoomBlock::factory()->for($room)->create([
        'reason' => RoomBlockReason::Maintenance,
        'starts_on' => '2026-10-16',
        'ends_on' => '2026-10-16',
    ]);
    RoomBlock::factory()->for($room)->completed()->create([
        'starts_on' => '2026-10-17',
        'ends_on' => '2026-10-17',
    ]);

    $this->get(route('owner.calendar', $this->property))
        ->assertInertia(fn (Assert $page) => $page
            ->component('owner/calendar')
            ->where('month', '2026-10')
            ->where('today', '2026-10-14')
            ->has('days', 31)
            ->where('days.30', '2026-10-31')
            ->has('rows', 1)
            ->where('rows.0.roomNumber', 'A101')
            ->where('rows.0.roomTypeName', '2BR Suite')
            ->has('rows.0.cells', 31)
            ->where('rows.0.cells.12.state', 'not_owned')
            ->where('rows.0.cells.13.state', 'booked')
            ->where('rows.0.cells.14.state', 'owner_stay')
            ->where('rows.0.cells.15.state', 'blocked')
            ->where('rows.0.cells.16.state', 'free')
            ->where('rows.0.cells.17.state', 'free')
            ->where('rows.0.cells.18.state', 'not_owned'));
});

test('the calendar defaults to the property business month', function () {
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-09-30']);

    $this->get(route('owner.calendar', $this->property))
        ->assertInertia(fn (Assert $page) => $page->where('month', '2026-09')->where('today', '2026-09-30'));
});

test('calendar accepts the endpoints of the month range', function (string $month) {
    $this->get(route('owner.calendar', ['property' => $this->property, 'month' => $month]))
        ->assertInertia(fn (Assert $page) => $page->where('month', $month));
})->with(['2024-10', '2027-10']);

test('calendar refuses invalid or out-of-range months', function (mixed $month) {
    $this->get(route('owner.calendar', ['property' => $this->property, 'month' => $month]))
        ->assertNotFound();
})->with(['2024-09', '2027-11', '2026-13', '2026-1', '2026-10-01', [['2026-10']]]);
