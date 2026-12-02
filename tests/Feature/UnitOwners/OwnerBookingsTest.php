<?php

use App\Models\BusinessDate;
use App\Services\UnitOwners\OwnerStays;
use App\Services\UnitOwners\UnitOwnerScope;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = unitOwnerProperty();
    $this->owner = makeUnitOwner($this->property);
    $this->actingAs(unitOwnerLogin($this->owner));
});

test('bookings filters by an owned night but reports the whole owned stay in the filtered unit', function () {
    $room = makeOwnedRoom($this->property, $this->owner, 'A101');
    $other = makeOwnedRoom($this->property, $this->owner, 'A102');
    bookRoomNights($room, '2026-10-13', '2026-10-17', ['adults' => 2, 'children' => 1]);
    bookRoomNights($other, '2026-10-15', '2026-10-16');

    $this->get(route('owner.bookings', [
        'property' => $this->property, 'room' => $room->id, 'from' => '2026-10-15', 'to' => '2026-10-15',
    ]))->assertInertia(fn (Assert $page) => $page
        ->component('owner/bookings')
        ->where('filters.room', $room->id)
        ->has('bookings.data', 1)
        ->where('bookings.data.0.roomNumber', 'A101')
        ->where('bookings.data.0.firstNight', '2026-10-13')
        ->where('bookings.data.0.lastNight', '2026-10-16')
        ->where('bookings.data.0.nights', 4)
        ->where('bookings.data.0.guests', '2 adults, 1 child')
        ->where('bookings.data.0.status.label', 'Confirmed')
        ->where('bookings.data.0.source', 'Direct'));
});

test('bookings paginates 25 per page newest first with filters in its links', function () {
    $room = makeOwnedRoom($this->property, $this->owner, 'A101');

    foreach (range(1, 26) as $offset) {
        $night = CarbonImmutable::parse('2026-10-01')->addDays($offset);
        bookRoomNights($room, $night->toDateString(), $night->addDay()->toDateString());
    }

    $filters = ['property' => $this->property, 'room' => $room->id, 'from' => '2026-10-01', 'to' => '2026-10-31'];
    $this->get(route('owner.bookings', $filters))
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings.data', 25)
            ->where('bookings.meta.total', 26)
            ->where('bookings.data.0.firstNight', '2026-10-27')
            ->where('bookings.meta.next_page_url', fn (?string $url): bool => $url !== null
                && str_contains($url, 'from=2026-10-01') && str_contains($url, 'room='.$room->id)));

    $this->get(route('owner.bookings', [...$filters, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings.data', 1)
            ->where('bookings.data.0.firstNight', '2026-10-02'));
});

test('bookings defaults to 30 days before and 90 days after the business date', function () {
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-15']);

    $this->get(route('owner.bookings', $this->property))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.from', '2026-09-15')
            ->where('filters.to', '2027-01-13'));
});

test('bookings refuses an invalid date range with 422', function (string $from, string $to) {
    $this->get(route('owner.bookings', ['property' => $this->property, 'from' => $from, 'to' => $to]))
        ->assertUnprocessable();
})->with([
    'longer than 366 days' => ['2026-01-01', '2027-01-03'],
    'reversed' => ['2026-10-16', '2026-10-15'],
    'invalid calendar date' => ['2026-02-31', '2026-03-02'],
]);

test('upcoming stays count all owned nights and sort by first owned night from today', function () {
    $room = makeOwnedRoom($this->property, $this->owner, 'A101', '2026-10-14');
    $second = makeOwnedRoom($this->property, $this->owner, 'A102');
    bookRoomNights($second, '2026-10-13', '2026-10-15');
    bookRoomNights($second, '2026-10-18', '2026-10-19');
    bookRoomNights($room, '2026-10-13', '2026-10-17')->nights()->update(['base_amount' => '50.25', 'amount' => '50.25']);

    $upcoming = app(OwnerStays::class)->upcoming(UnitOwnerScope::forOwner($this->owner), CarbonImmutable::parse('2026-10-14'), 1, true);

    expect($upcoming)->toHaveCount(1)
        ->and($upcoming[0]->roomNumber)->toBe('A101')
        ->and($upcoming[0]->firstNight)->toBe('2026-10-14')
        ->and($upcoming[0]->nights)->toBe(3)
        ->and($upcoming[0]->amount)->toBe('150.75');
});

test('bookings answers 404 for a page number beyond the cap', function () {
    $this->get(route('owner.bookings', ['property' => $this->property, 'page' => 10001]))->assertNotFound();
});
