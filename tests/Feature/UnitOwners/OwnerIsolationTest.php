<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\RoomOwnerContract;
use App\Models\RoomType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = unitOwnerProperty();
    $this->owner = makeUnitOwner($this->property);
    $this->login = unitOwnerLogin($this->owner);
    $this->actingAs($this->login);
});

test('calendar and bookings show only this unit owner’s rooms and reject foreign room filters', function () {
    $otherOwner = makeUnitOwner($this->property);
    $mine = makeOwnedRoom($this->property, $this->owner, 'A101');
    $other = makeOwnedRoom($this->property, $otherOwner, 'A102');
    $otherProperty = unitOwnerProperty();
    $foreign = makeOwnedRoom($otherProperty, makeUnitOwner($otherProperty), 'B201');
    foreach ([$mine, $other, $foreign] as $room) {
        bookRoomNights($room, '2026-10-14', '2026-10-15');
    }

    $this->get(route('owner.calendar', $this->property))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.roomId', $mine->id));

    $this->get(route('owner.bookings', $this->property))
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings.data', 1)
            ->where('bookings.data.0.roomNumber', 'A101')
            ->has('roomOptions', 1)
            ->where('roomOptions.0.value', (string) $mine->id));

    foreach (['owner.calendar', 'owner.bookings'] as $name) {
        foreach ([$other->id, $foreign->id, [$mine->id]] as $room) {
            $this->get(route($name, ['property' => $this->property, 'room' => $room]))->assertNotFound();
        }
        $this->get(route($name, $otherProperty))->assertNotFound();
    }
});

test('units of one reservation are isolated and amounts follow the property setting', function () {
    $otherOwner = makeUnitOwner($this->property);
    $mine = makeOwnedRoom($this->property, $this->owner, 'A101');
    $other = makeOwnedRoom($this->property, $otherOwner, 'A102');
    $first = bookRoomNights($mine, '2026-10-14', '2026-10-16');
    $first->nights()->update(['base_amount' => '51.25', 'amount' => '51.25']);
    $second = bookRoomNights($other, '2026-10-14', '2026-10-15');
    $second->nights()->update(['base_amount' => '900.00', 'amount' => '900.00']);
    $second->reservation()->associate($first->reservation)->save();

    $url = route('owner.bookings', $this->property);
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('showAmounts', false)
        ->where('currency', null)
        ->has('bookings.data', 1)
        ->where('bookings.data.0.roomNumber', 'A101')
        ->where('bookings.data.0.nights', 2)
        ->where('bookings.data.0.amount', null));

    $this->property->settings()->update(['unit_owner_show_amounts' => true]);
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('showAmounts', true)
        ->has('bookings.data', 1)
        ->where('bookings.data.0.roomNumber', 'A101')
        ->where('bookings.data.0.amount', '102.50')
        ->missing('bookings.data.0.tax'));

    $this->actingAs(unitOwnerLogin($otherOwner))->get($url)
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings.data', 1)
            ->where('bookings.data.0.roomNumber', 'A102')
            ->where('bookings.data.0.nights', 1)
            ->where('bookings.data.0.amount', '900.00'));
});

test('a moved stay follows the room assignment of each night on both pages', function () {
    $otherOwner = makeUnitOwner($this->property);
    $mine = makeOwnedRoom($this->property, $this->owner, 'A101');
    $other = makeOwnedRoom($this->property, $otherOwner, 'A102');
    $stay = bookRoomNights($mine, '2026-10-14', '2026-10-17');
    $stay->nights()->update(['base_amount' => '20.25', 'amount' => '20.25']);
    $stay->nights()->where('date', '2026-10-16')->update(['room_id' => $other->id, 'base_amount' => '30.00', 'amount' => '30.00']);
    $this->property->settings()->update(['unit_owner_show_amounts' => true]);

    $calendar = route('owner.calendar', $this->property);
    $bookings = route('owner.bookings', $this->property);
    $this->get($calendar)->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)
        ->where('rows.0.roomId', $mine->id)
        ->where('rows.0.cells.13.state', 'booked')
        ->where('rows.0.cells.14.state', 'booked')
        ->where('rows.0.cells.15.state', 'free'));
    $this->get($bookings)->assertInertia(fn (Assert $page) => $page
        ->has('bookings.data', 1)
        ->where('bookings.data.0.firstNight', '2026-10-14')
        ->where('bookings.data.0.lastNight', '2026-10-15')
        ->where('bookings.data.0.amount', '40.50'));

    $this->actingAs(unitOwnerLogin($otherOwner));
    $this->get($calendar)->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)
        ->where('rows.0.roomId', $other->id)
        ->where('rows.0.cells.14.state', 'free')
        ->where('rows.0.cells.15.state', 'booked'));
    $this->get($bookings)->assertInertia(fn (Assert $page) => $page
        ->has('bookings.data', 1)
        ->where('bookings.data.0.firstNight', '2026-10-16')
        ->where('bookings.data.0.lastNight', '2026-10-16')
        ->where('bookings.data.0.amount', '30.00'));
});

test('the handover day belongs to the new unit owner and neither sees nights outside their window', function () {
    $newOwner = makeUnitOwner($this->property);
    $room = makeOwnedRoom($this->property, $this->owner, 'A101', '2026-10-14', '2026-10-15');
    RoomOwnerContract::factory()->for($room)->for($newOwner)->create([
        'property_id' => $this->property->id,
        'starts_on' => '2026-10-16',
        'ends_on' => '2026-10-17',
    ]);
    bookRoomNights($room, '2026-10-13', '2026-10-19');

    $calendar = route('owner.calendar', $this->property);
    $bookings = route('owner.bookings', $this->property);
    $this->get($calendar)->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.cells.12.state', 'not_owned')
        ->where('rows.0.cells.13.state', 'booked')
        ->where('rows.0.cells.14.state', 'booked')
        ->where('rows.0.cells.15.state', 'not_owned'));
    $this->get($bookings)->assertInertia(fn (Assert $page) => $page
        ->has('bookings.data', 1)
        ->where('bookings.data.0.firstNight', '2026-10-14')
        ->where('bookings.data.0.lastNight', '2026-10-15'));

    $this->actingAs(unitOwnerLogin($newOwner));
    $this->get($calendar)->assertInertia(fn (Assert $page) => $page
        ->where('rows.0.cells.14.state', 'not_owned')
        ->where('rows.0.cells.15.state', 'booked')
        ->where('rows.0.cells.16.state', 'booked')
        ->where('rows.0.cells.17.state', 'not_owned'));
    $this->get($bookings)->assertInertia(fn (Assert $page) => $page
        ->has('bookings.data', 1)
        ->where('bookings.data.0.firstNight', '2026-10-16')
        ->where('bookings.data.0.lastNight', '2026-10-17'));
});

test('raw Inertia props contain no guest contacts, names, reservation codes or notes', function (string $name) {
    $room = makeOwnedRoom($this->property, $this->owner, 'A101');
    $reservation = bookRoomNights($room, '2026-10-14', '2026-10-15')->reservation;
    $reservation->update(['notes' => 'Private note about the booking']);
    $reservation->booker->update([
        'full_name' => 'Hidden Guest Name',
        'phone' => '+601122223333',
        'email' => 'hidden-booker@example.test',
    ]);

    $response = $this->get(route($name, $this->property), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()) ?? '',
    ])->assertOk();
    $props = json_encode($response->json('props'), JSON_THROW_ON_ERROR);

    foreach ([
        'Hidden Guest Name',
        '+601122223333',
        'hidden-booker@example.test',
        'Private note about the booking',
        $reservation->reference,
        $reservation->short_code,
    ] as $privateValue) {
        expect($props)->not->toContain($privateValue);
    }
})->with(['owner.calendar', 'owner.bookings']);

test('cancelled, no-show, unassigned and bed bookings are absent from the pages', function () {
    $room = makeOwnedRoom($this->property, $this->owner, 'A101');
    $dorm = makeOwnedRoom($this->property, $this->owner, 'A102');
    $dorm->roomType()->associate(RoomType::factory()->bed()->for($this->property)->create())->save();

    bookRoomNights($room, '2026-10-14', '2026-10-15', ['status' => 'cancelled']);
    bookRoomNights($room, '2026-10-15', '2026-10-16', ['status' => 'no_show']);
    bookRoomNights($room, '2026-10-16', '2026-10-17')->nights()->update(['room_id' => null]);
    bookRoomNights($dorm, '2026-10-17', '2026-10-18');
    bookRoomNights($room, '2026-10-18', '2026-10-19');

    $this->get(route('owner.calendar', $this->property))
        ->assertInertia(fn (Assert $page) => $page
            ->has('rows', 1)
            ->where('rows.0.roomId', $room->id)
            ->where('rows.0.cells.13.state', 'free')
            ->where('rows.0.cells.14.state', 'free')
            ->where('rows.0.cells.15.state', 'free')
            ->where('rows.0.cells.17.state', 'booked'));

    $this->get(route('owner.bookings', $this->property))
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings.data', 1)
            ->where('bookings.data.0.firstNight', '2026-10-18')
            ->has('roomOptions', 1));
});

test('calendar and bookings use a flat query count as rooms and stays grow', function (string $name) {
    $room = makeOwnedRoom($this->property, $this->owner, 'A101');
    bookRoomNights($room, '2026-10-14', '2026-10-15');
    $url = route($name, $this->property);
    $this->get($url)->assertOk();

    $countQueries = function () use ($url): int {
        $previous = Model::preventsLazyLoading();
        Model::preventLazyLoading();
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            Model::preventLazyLoading($previous);
        }
    };

    $initial = $countQueries();
    foreach (range(2, 5) as $number) {
        $room = makeOwnedRoom($this->property, $this->owner, 'A10'.$number);
        bookRoomNights($room, '2026-10-14', '2026-10-15');
        bookRoomNights($room, '2026-10-16', '2026-10-17');
    }

    expect($countQueries())->toBe($initial);
})->with(['owner.calendar', 'owner.bookings']);
