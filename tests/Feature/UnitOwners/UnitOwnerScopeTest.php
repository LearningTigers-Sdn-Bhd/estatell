<?php

use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomOwnerContract;
use App\Models\RoomType;
use App\Models\User;
use App\Services\UnitOwners\UnitOwnerScope;
use Illuminate\Database\QueryException;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

beforeEach(function () {
    $this->property = unitOwnerProperty();
    $this->tan = makeUnitOwner($this->property, ['name' => 'Tan']);
    $this->lim = makeUnitOwner($this->property, ['name' => 'Lim']);
});

test('the scope sees only the nights of its own rooms', function () {
    $tanRoom = makeOwnedRoom($this->property, $this->tan, 'A-12-03');
    $limRoom = makeOwnedRoom($this->property, $this->lim, 'A-15-08');
    bookRoomNights($tanRoom, '2026-10-14', '2026-10-17');
    bookRoomNights($limRoom, '2026-10-14', '2026-10-16');

    $tan = UnitOwnerScope::forOwner($this->tan)->nights()->pluck('unit_nights.room_id');
    $lim = UnitOwnerScope::forOwner($this->lim)->nights()->pluck('unit_nights.room_id');

    expect($tan)->toHaveCount(3)->each->toBe($tanRoom->id)
        ->and($lim)->toHaveCount(2)->each->toBe($limRoom->id);
});

test('a handover splits the nights by date and the handover day belongs to the new owner', function () {
    $room = makeOwnedRoom($this->property, $this->tan, 'A-12-03', '2026-01-01', '2026-10-14');
    RoomOwnerContract::factory()->create(['property_id' => $this->property->id, 'room_id' => $room->id, 'unit_owner_id' => $this->lim->id, 'starts_on' => '2026-10-15']);
    bookRoomNights($room, '2026-10-13', '2026-10-17');

    $tan = UnitOwnerScope::forOwner($this->tan)->nights()->orderBy('unit_nights.date')->pluck('unit_nights.date');
    $lim = UnitOwnerScope::forOwner($this->lim)->nights()->orderBy('unit_nights.date')->pluck('unit_nights.date');

    expect($tan->all())->toBe(['2026-10-13', '2026-10-14'])
        ->and($lim->all())->toBe(['2026-10-15', '2026-10-16']);
});

test('a stay that moves between rooms of two owners credits each owner for their own nights', function () {
    $tanRoom = makeOwnedRoom($this->property, $this->tan, 'A-12-03');
    $limRoom = makeOwnedRoom($this->property, $this->lim, 'A-15-08');
    $unit = bookRoomNights($tanRoom, '2026-10-14', '2026-10-17');
    $unit->nights()->where('date', '2026-10-16')->update(['room_id' => $limRoom->id]);

    expect(UnitOwnerScope::forOwner($this->tan)->nights()->count())->toBe(2)
        ->and(UnitOwnerScope::forOwner($this->lim)->nights()->count())->toBe(1);
});

test('only Confirmed, Checked in and Checked out units are seen', function (string $status, bool $seen) {
    $room = makeOwnedRoom($this->property, $this->tan, 'A-12-03');
    bookRoomNights($room, '2026-10-14', '2026-10-15', ['status' => $status]);

    expect(UnitOwnerScope::forOwner($this->tan)->nights()->count())->toBe($seen ? 1 : 0);
})->with([
    'confirmed' => ['confirmed', true],
    'checked in' => ['checked_in', true],
    'checked out' => ['checked_out', true],
    'cancelled' => ['cancelled', false],
    'no show' => ['no_show', false],
]);

test('roomIds lists every room the owner ever owned and ownsRoom says whether a room is theirs', function () {
    $mine = makeOwnedRoom($this->property, $this->tan, 'A-12-03');
    $old = makeOwnedRoom($this->property, $this->tan, 'B-01-01', '2025-01-01', '2025-12-31');
    $other = makeOwnedRoom($this->property, $this->lim, 'A-15-08');
    $scope = UnitOwnerScope::forOwner($this->tan);

    expect($scope->roomIds())->toEqualCanonicalizing([$mine->id, $old->id])
        ->and($scope->ownsRoom($mine->id))->toBeTrue()
        ->and($scope->ownsRoom($other->id))->toBeFalse();
});

test('a room cannot have two owners at once', function () {
    $room = makeOwnedRoom($this->property, $this->tan, 'A-12-03', '2026-01-01', null);

    expect(fn () => RoomOwnerContract::factory()->create([
        'property_id' => $this->property->id,
        'room_id' => $room->id,
        'unit_owner_id' => $this->lim->id,
        'starts_on' => '2026-06-01',
    ]))->toThrow(QueryException::class);
});

test('blocks are read for the owner rooms only', function () {
    $mine = makeOwnedRoom($this->property, $this->tan, 'A-12-03');
    $other = makeOwnedRoom($this->property, $this->lim, 'A-15-08');
    $admin = User::factory()->create();

    foreach ([$mine, $other] as $room) {
        (new RoomBlock)->forceFill(['property_id' => $this->property->id, 'room_id' => $room->id, 'reason' => 'maintenance', 'starts_on' => '2026-10-14', 'ends_on' => '2026-10-16', 'created_by' => $admin->id])->save();
    }

    expect(UnitOwnerScope::forOwner($this->tan)->blocks()->pluck('room_blocks.room_id')->all())->toBe([$mine->id]);
});

test('a bed room type is never part of the scope', function () {
    $property = unitOwnerProperty();
    $owner = makeUnitOwner($property);
    $bedType = RoomType::factory()->for($property)->bed()->create(['name' => 'Dorm']);
    $room = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $bedType->id, 'number' => 'D1']);
    RoomOwnerContract::factory()->create([
        'property_id' => $property->id, 'room_id' => $room->id, 'unit_owner_id' => $owner->id, 'starts_on' => '2026-01-01', 'ends_on' => null,
    ]);
    bookRoomNights($room, '2026-03-01', '2026-03-03');

    $scope = UnitOwnerScope::forOwner($owner);

    expect($scope->roomIds())->toBe([])
        ->and($scope->nights()->count())->toBe(0);
});
