<?php

use App\Actions\Housekeeping\AssignHousekeeper;
use App\Actions\Housekeeping\BulkUpdateRooms;
use App\Actions\Housekeeping\SetNeedsMaintenance;
use App\Actions\Housekeeping\StartRoomCleaning;
use App\Enums\HousekeepingBulkAction;
use App\Enums\HousekeepingStatus;
use App\Enums\PermissionEnum;
use App\Models\BusinessDate;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Room;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A live property with Dirty rooms 101 to 112, a manager who assigns, a housekeeper and a staff member who can block
 * rooms.
 *
 * @return array{property: Property, rooms: list<Room>, manager: User, housekeeper: User, blocker: User}
 */
function housekeepingNotificationSetup(): array
{
    $property = Property::factory()->live()->create();
    PropertySetting::factory()->for($property)->create(['time_zone' => 'Asia/Kuala_Lumpur']);
    BusinessDate::factory()->create(['property_id' => $property->id, 'date' => '2026-10-14']);
    $rooms = [];

    foreach (range(101, 112) as $number) {
        $room = Room::factory()->for($property)->create(['number' => (string) $number]);
        $room->status->forceFill(['status' => HousekeepingStatus::Dirty])->save();
        $rooms[] = $room->load('status');
    }

    return [
        'property' => $property,
        'rooms' => $rooms,
        'manager' => User::factory()->for($property)->withPermissions([PermissionEnum::HousekeepingUpdate, PermissionEnum::HousekeepingEditTimes])->create(['name' => 'Mira']),
        'housekeeper' => User::factory()->for($property)->withPermissions([PermissionEnum::HousekeepingView, PermissionEnum::HousekeepingUpdate])->create(['name' => 'Ana']),
        'blocker' => User::factory()->for($property)->withPermissions([PermissionEnum::RoomsBlock])->create(['name' => 'Desk']),
    ];
}

/**
 * @return list<array<string, mixed>>
 */
function housekeepingNotificationsOf(User $user): array
{
    return DatabaseNotification::query()->whereMorphedTo('notifiable', $user)->get()->map(fn (DatabaseNotification $notification): array => $notification->data)->all();
}

it('tells the housekeeper a room was assigned to them, once, and not on a clear or a self-assignment', function () {
    $setup = housekeepingNotificationSetup();
    [$room] = $setup['rooms'];

    app(AssignHousekeeper::class)($setup['manager'], $room, $setup['housekeeper']);
    app(AssignHousekeeper::class)($setup['manager'], $room, $setup['housekeeper']);
    app(AssignHousekeeper::class)($setup['manager'], $room, null);
    app(AssignHousekeeper::class)($setup['manager'], $room, $setup['manager']);

    expect(housekeepingNotificationsOf($setup['housekeeper']))->toEqual([[
        'type' => 'room_assigned',
        'title' => 'Room 101 assigned to you',
        'body' => 'Assigned by Mira',
        'property_code' => $setup['property']->code,
        'url' => route('housekeeping.index', ['property' => $setup['property']->code]),
    ]])->and(housekeepingNotificationsOf($setup['manager']))->toBe([]);
});

it('sends one message for a bulk assign, naming ten rooms and counting the rest', function () {
    $setup = housekeepingNotificationSetup();

    app(BulkUpdateRooms::class)($setup['manager'], collect($setup['rooms']), HousekeepingBulkAction::Assign, $setup['housekeeper']);

    [$data] = housekeepingNotificationsOf($setup['housekeeper']);
    expect(housekeepingNotificationsOf($setup['housekeeper']))->toHaveCount(1)
        ->and($data['title'])->toBe('12 rooms assigned to you')
        ->and($data['body'])->toBe('Rooms 101, 102, 103, 104, 105, 106, 107, 108, 109, 110 and 2 more · Assigned by Mira');
});

it('sends nothing when the housekeeper is made the assignee by starting to clean', function () {
    $setup = housekeepingNotificationSetup();

    app(StartRoomCleaning::class)($setup['manager'], $setup['rooms'][0], $setup['housekeeper']);

    expect($setup['rooms'][0]->status->refresh()->assigned_to)->toBe($setup['housekeeper']->id)
        ->and(DatabaseNotification::query()->count())->toBe(0);
});

it('tells staff who can block rooms that a room needs maintenance, but not the person who flagged it or a cleared flag', function () {
    $setup = housekeepingNotificationSetup();
    [$room] = $setup['rooms'];

    app(SetNeedsMaintenance::class)($setup['housekeeper'], $room, true);
    app(SetNeedsMaintenance::class)($setup['housekeeper'], $room, true);
    app(SetNeedsMaintenance::class)($setup['blocker'], $room, false);
    app(SetNeedsMaintenance::class)($setup['blocker'], $room, true);

    expect(housekeepingNotificationsOf($setup['blocker']))->toHaveCount(1)
        ->and(housekeepingNotificationsOf($setup['blocker'])[0]['title'])->toBe('Room 101 needs maintenance')
        ->and(housekeepingNotificationsOf($setup['blocker'])[0]['body'])->toBe('Flagged by Ana')
        ->and(housekeepingNotificationsOf($setup['housekeeper']))->toBe([]);
});

it('sends one maintenance message for the rooms a bulk flag changed', function () {
    $setup = housekeepingNotificationSetup();
    app(SetNeedsMaintenance::class)($setup['housekeeper'], $setup['rooms'][0], true, notify: false);

    app(BulkUpdateRooms::class)($setup['housekeeper'], collect(array_slice($setup['rooms'], 0, 3)), HousekeepingBulkAction::NeedsMaintenance);

    expect(housekeepingNotificationsOf($setup['blocker']))->toHaveCount(1)
        ->and(housekeepingNotificationsOf($setup['blocker'])[0]['title'])->toBe('2 rooms need maintenance')
        ->and(housekeepingNotificationsOf($setup['blocker'])[0]['body'])->toBe('Rooms 102, 103 · Flagged by Ana');
});
