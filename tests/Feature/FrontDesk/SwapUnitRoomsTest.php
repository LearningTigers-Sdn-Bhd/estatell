<?php

use App\Actions\FrontDesk\SwapUnitRooms;
use App\Actions\Reservations\AssignmentResult;
use App\Enums\DefaultRoleEnum;
use App\Enums\UnitStatus;
use App\Events\StayRoomChanged;
use App\Models\Bed;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/RoomMoveSetup.php';

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * @param  array<string, mixed>  $setup
 */
function swapRooms(array $setup, ReservationUnit $other, string $reason = 'Guest is here, room not ready'): AssignmentResult
{
    return app(SwapUnitRooms::class)($setup['user'], $setup['unit'], $other, $reason);
}

/**
 * @param  array<string, mixed>  $setup
 */
function swapUrl(array $setup, string $route = 'swap'): string
{
    return route('reservations.units.'.$route, ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id, 'unit' => $setup['unit']->id]);
}

test('two guests of the same dates swap while the last guest is still in the first room', function () {
    $setup = moveSetup();
    $other = moveOtherUnit($setup, $setup['rooms']['102']);
    $dueOut = moveOtherUnit($setup, $setup['rooms']['101'], '-2 days', '+0 days');
    $dueOut->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDays(2)])->save();
    // Nothing else is free: the hotel is full.
    moveOtherUnit($setup, $setup['rooms']['103']);
    moveOtherUnit($setup, $setup['rooms']['201']);
    Event::fake([StayRoomChanged::class]);

    $result = swapRooms($setup, $other);

    expect($result->isRefused())->toBeFalse()
        ->and(moveRooms($setup['unit']))->toBe(['102', '102', '102'])
        ->and(moveRooms($other))->toBe(['101', '101', '101'])
        ->and(moveRooms($dueOut))->toBe(['101', '101']);

    $logs = Activity::query()->where('event', 'reservation.room_swapped')->orderBy('id')->get();

    expect($logs)->toHaveCount(2)
        ->and($logs->map(fn (Activity $log): array => [$log->properties['from'], $log->properties['to'], $log->properties['reason']])->all())->toBe([
            ['102', '101', 'Guest is here, room not ready'],
            ['101', '102', 'Guest is here, room not ready'],
        ]);
    Event::assertDispatchedTimes(StayRoomChanged::class, 2);
});

test('different dates swap when nobody else is in the way', function (string $arrival, string $departure) {
    $setup = moveSetup();
    $other = moveOtherUnit($setup, $setup['rooms']['102'], $arrival, $departure);

    expect(swapRooms($setup, $other)->isRefused())->toBeFalse()
        ->and(array_unique(moveRooms($setup['unit'])))->toBe(['102'])
        ->and(array_unique(moveRooms($other)))->toBe(['101']);
})->with([
    'leaves later' => ['+0 days', '+6 days'],
    'leaves earlier' => ['+0 days', '+1 day'],
    'arrives later' => ['+2 days', '+5 days'],
]);

test('a later booking in either room stops a swap of different dates', function (string $room, string $blockedPlace) {
    $setup = moveSetup();
    // The guest in 102 stays six nights, so a booking in 101 after night three is in the way. A booking in 102 before the
    // other guest arrives stops it the other way round.
    $other = $room === '101' ? moveOtherUnit($setup, $setup['rooms']['102'], '+0 days', '+6 days') : moveOtherUnit($setup, $setup['rooms']['102'], '+1 day', '+3 days');
    $third = $room === '101' ? moveOtherUnit($setup, $setup['rooms']['101'], '+4 days', '+5 days') : moveOtherUnit($setup, $setup['rooms']['102'], '+0 days', '+1 day');

    $result = swapRooms($setup, $other);

    expect($result->refusal)->toBe(AssignmentResult::REFUSAL_SWAP_ROOM_TAKEN)
        ->and($result->place)->toBe($blockedPlace)
        ->and($result->date?->toDateString())->toBe($third->arrival_date->toDateString())
        ->and(moveRooms($setup['unit']))->toBe(['101', '101', '101'])
        ->and(array_unique(moveRooms($other)))->toBe(['102'])
        ->and(Activity::query()->where('event', 'reservation.room_swapped')->exists())->toBeFalse();
})->with([
    'the other guest stays into it' => ['101', '101'],
    'this guest arrives into it' => ['102', '102'],
]);

test('a checked-in guest swaps from tonight and keeps the nights already slept', function () {
    $setup = moveSetup(['arrival_date' => today()->subDay()->toDateString(), 'departure_date' => today()->addDays(2)->toDateString(), 'status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDay()]);
    $other = moveOtherUnit($setup, $setup['rooms']['102'], '+0 days', '+2 days');

    expect(swapRooms($setup, $other)->isRefused())->toBeFalse()
        ->and(moveRooms($setup['unit']))->toBe(['101', '102', '102'])
        ->and(moveRooms($other))->toBe(['101', '101']);
});

test('guests in two room types sold on both plans swap, and the prices stay', function () {
    $setup = moveSetup();
    $other = moveOtherUnit($setup, $setup['rooms']['201']);
    $prices = fn (): array => UnitNight::query()->orderBy('id')->pluck('amount')->all();
    $before = $prices();

    expect(swapRooms($setup, $other)->isRefused())->toBeFalse()
        ->and($setup['unit']->fresh()->room_type_id)->toBe($setup['deluxe']->id)
        ->and($other->fresh()->room_type_id)->toBe($setup['standard']->id)
        ->and(moveRooms($setup['unit']))->toBe(['201', '201', '201'])
        ->and($prices())->toBe($before);
});

test('two beds swap', function () {
    $setup = moveSetup();
    $dorm = RoomType::factory()->bed()->for($setup['property'])->create();
    $room = Room::factory()->for($setup['property'])->create(['room_type_id' => $dorm->id, 'number' => 'D1']);
    $setup['plan']->roomTypes()->attach($dorm);
    [$setup['unit'], $other] = collect(['Bed 1', 'Bed 2'])->map(function (string $label) use ($setup, $dorm, $room): ReservationUnit {
        $unit = ReservationUnit::factory()->for($setup['reservation'])->withNights()->create([
            'room_type_id' => $dorm->id, 'rate_plan_id' => $setup['plan']->id,
            'arrival_date' => today()->toDateString(), 'departure_date' => today()->addDay()->toDateString(),
        ]);
        $unit->nights()->update(['bed_id' => Bed::factory()->create(['room_id' => $room->id, 'label' => $label])->id]);

        return $unit;
    })->all();

    expect(swapRooms($setup, $other)->isRefused())->toBeFalse()
        ->and($setup['unit']->nights()->with('bed')->sole()->bed->label)->toBe('Bed 2')
        ->and($other->nights()->with('bed')->sole()->bed->label)->toBe('Bed 1');
});

test('a swap is refused and writes nothing when a rule fails', function (string $case, string $refusal) {
    $setup = moveSetup(linkDeluxe: $case !== 'room type not linked');
    $other = moveOtherUnit($setup, $setup['rooms'][in_array($case, ['room type not linked', 'mid-stay type change'], true) ? '201' : '102']);
    $reason = 'Guest asked';

    match ($case) {
        'no reason' => $reason = '  ',
        'closed' => $other->forceFill(['status' => UnitStatus::Cancelled])->save(),
        'no room yet' => $other->nights()->update(['room_id' => null]),
        'changes room' => $other->nights()->whereDate('date', today())->update(['room_id' => $setup['rooms']['103']->id]),
        'room block' => RoomBlock::factory()->create(['property_id' => $setup['property']->id, 'room_id' => $setup['rooms']['102']->id, 'starts_on' => today()->addDay(), 'ends_on' => today()->addDay()]),
        'itself' => $other = $setup['unit'],
        'mid-stay type change' => $other->forceFill(['arrival_date' => today()->subDay()])->save(),
        'room type not linked' => null,
    };

    expect(swapRooms($setup, $other, $reason)->refusal)->toBe($refusal)
        ->and(moveRooms($setup['unit']))->toBe(['101', '101', '101'])
        ->and(Activity::query()->where('event', 'reservation.room_swapped')->exists())->toBeFalse();
})->with([
    ['no reason', AssignmentResult::REFUSAL_REASON_REQUIRED],
    ['closed', AssignmentResult::REFUSAL_UNIT_NOT_OPEN],
    ['no room yet', AssignmentResult::REFUSAL_SWAP_NO_ROOM],
    ['changes room', AssignmentResult::REFUSAL_SWAP_NO_ROOM],
    ['room block', AssignmentResult::REFUSAL_SWAP_ROOM_TAKEN],
    ['itself', AssignmentResult::REFUSAL_SWAP_UNIT_NOT_FOUND],
    ['room type not linked', AssignmentResult::REFUSAL_ROOM_TYPE_NOT_ALLOWED],
    ['mid-stay type change', AssignmentResult::REFUSAL_WHOLE_STAY_REQUIRED],
]);

test('the preview lists every overlapping guest, the ones who can swap first and the others with the reason', function () {
    $setup = moveSetup();
    $longer = moveOtherUnit($setup, $setup['rooms']['102'], '+0 days', '+6 days');
    $same = moveOtherUnit($setup, $setup['rooms']['103']);
    $deluxe = Room::factory()->for($setup['property'])->create(['room_type_id' => $setup['deluxe']->id, 'number' => '100']);
    $otherType = moveOtherUnit($setup, $deluxe);
    // 101 has a booking on night eight, so the guest of 201 (eight nights) cannot come to it.
    moveOtherUnit($setup, $setup['rooms']['101'], '+7 days', '+8 days');
    $clash = moveOtherUnit($setup, $setup['rooms']['201'], '+0 days', '+8 days');

    $preview = $this->actingAs($setup['user'])->postJson(swapUrl($setup, 'swap-preview'))->assertOk()->json();

    expect($preview['current'])->toBe('101')
        ->and($preview['error'])->toBeNull()
        ->and(array_column($preview['options'], 'room'))->toBe(['103', '100', '102', '201'])
        ->and(array_column($preview['options'], 'sameDates'))->toBe([true, true, false, false])
        ->and(array_column($preview['options'], 'id'))->toBe([$same->id, $otherType->id, $longer->id, $clash->id])
        ->and(array_column($preview['options'], 'reason'))->toBe([null, null, null, '101 is taken on 17 Oct 2026, so these stays cannot swap.']);

    RoomBlock::factory()->create(['property_id' => $setup['property']->id, 'room_id' => $setup['rooms']['101']->id, 'starts_on' => today()->addDays(4), 'ends_on' => today()->addDays(4)]);

    expect($this->postJson(swapUrl($setup, 'swap-preview'), ['other_unit_id' => $longer->id])->json('pickError'))
        ->toBe('101 is taken on 14 Oct 2026, so these stays cannot swap.');
});

test('the preview greys out a guest whose room type the rate plan does not sell', function () {
    $setup = moveSetup(linkDeluxe: false);
    $deluxe = moveOtherUnit($setup, $setup['rooms']['201']);

    $options = $this->actingAs($setup['user'])->postJson(swapUrl($setup, 'swap-preview'))->assertOk()->json('options');

    expect($options)->toHaveCount(1)
        ->and($options[0]['id'])->toBe($deluxe->id)
        ->and($options[0]['reason'])->toBe('The room types differ, and one of them is not sold on the other guest\'s rate plan.');
});

test('the preview reads the same number of queries however many guests it lists', function () {
    $setup = moveSetup();
    moveOtherUnit($setup, $setup['rooms']['102']);
    $count = function () use ($setup): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($setup['user'])->postJson(swapUrl($setup, 'swap-preview'))->assertOk();

        return count(DB::getQueryLog());
    };
    $count();
    $one = $count();
    moveOtherUnit($setup, $setup['rooms']['103']);
    moveOtherUnit($setup, $setup['rooms']['201']);

    expect($count())->toBe($one);
});

test('a unit with no room says why it cannot swap', function () {
    $setup = moveSetup();
    $setup['unit']->nights()->update(['room_id' => null]);

    expect($this->actingAs($setup['user'])->postJson(swapUrl($setup, 'swap-preview'))->json('error'))
        ->toBe('Each guest needs one room or bed for the rest of the stay before a swap.');
});

test('the swap route swaps, needs reservations.manage and stays inside the property', function () {
    $setup = moveSetup();
    $other = moveOtherUnit($setup, $setup['rooms']['102']);
    $foreign = moveSetup();
    $payload = ['other_unit_id' => $other->id, 'reason' => 'Guest is here'];

    $this->actingAs(User::factory()->withRole(DefaultRoleEnum::Housekeeping)->create(['property_id' => $setup['property']->id]))
        ->post(swapUrl($setup), $payload)->assertForbidden();

    $this->actingAs($foreign['user'])->post(route('reservations.units.swap', [
        'property' => $foreign['property']->code, 'reservation' => $setup['reservation']->id, 'unit' => $setup['unit']->id,
    ]), $payload)->assertNotFound();

    $this->actingAs($setup['user'])->post(swapUrl($setup), ['other_unit_id' => $foreign['unit']->id, 'reason' => 'x'])
        ->assertSessionHasErrors(['other_unit_id' => 'Choose a guest to swap with.']);
    $this->post(swapUrl($setup), [...$payload, 'reason' => ''])->assertSessionHasErrors('reason');

    expect(moveRooms($setup['unit']))->toBe(['101', '101', '101']);

    $this->post(swapUrl($setup), $payload)->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', 'Rooms swapped.');

    expect(moveRooms($setup['unit']))->toBe(['102', '102', '102']);

    $this->get(route('reservations.activity', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('activity.data', fn ($entries) => collect($entries)->contains(
            fn (array $entry): bool => $entry['text'] === 'Room swapped: 101 to 102' && $entry['reason'] === 'Guest is here')));
});
