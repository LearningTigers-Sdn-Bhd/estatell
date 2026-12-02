<?php

use App\Actions\UnitOwners\AssignRoomOwner;
use App\Enums\PermissionEnum;
use App\Models\Room;
use App\Models\RoomOwnerContract;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = unitOwnerProperty();
    $this->staff = User::factory()->for($this->property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $this->unitOwner = makeUnitOwner($this->property);
    $this->url = route('settings.unit-owners.index', ['property' => $this->property]);
    $this->unitsUrl = "$this->url/{$this->unitOwner->id}/units";
    $this->actingAs($this->staff);
});

test('staff can assign a unit, end ownership and hand it over on the following date', function () {
    $room = Room::factory()->for($this->property)->create(['number' => 'A-12']);
    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('rooms.0.id', $room->id));

    $this->post($this->unitsUrl, ['room_id' => $room->id, 'starts_on' => '2026-10-01', 'share' => '62.50'])
        ->assertRedirect($this->url)->assertInertiaFlash('toast.type', 'success');
    $contract = $room->ownerContracts()->sole();
    expect($contract->owner_share_percent)->toBe('62.50');
    expect(Activity::forSubject($this->unitOwner)->where('event', 'unit-owner.room-assigned')->sole()->getProperty('owner_share_percent'))
        ->toBe('62.50');

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->has('rooms', 0)
        ->where('owners.0.units.0.roomNumber', 'A-12')
        ->where('owners.0.units.0.startsOn', '2026-10-01')
        ->where('owners.0.units.0.sharePercent', '62.50')
        ->where('owners.0.units.0.endsOn', null));

    $this->post("$this->unitsUrl/$contract->id/end", ['ends_on' => '2026-10-10'])
        ->assertRedirect($this->url)->assertInertiaFlash('toast.type', 'success');
    expect($contract->refresh()->ends_on->toDateString())->toBe('2026-10-10');

    $nextUnitOwner = makeUnitOwner($this->property);
    $nextUrl = "$this->url/$nextUnitOwner->id/units";
    $this->post($nextUrl, ['room_id' => $room->id, 'starts_on' => '2026-10-10', 'share' => '62.50'])
        ->assertInertiaFlash('toast.type', 'error');
    $this->post($nextUrl, ['room_id' => $room->id, 'starts_on' => '2026-10-11', 'share' => '62.50'])
        ->assertInertiaFlash('toast.type', 'success');

    expect($room->ownerContracts()->orderBy('starts_on')->pluck('unit_owner_id')->all())
        ->toBe([$this->unitOwner->id, $nextUnitOwner->id])
        ->and(Activity::forSubject($this->unitOwner)->where('event', 'like', 'unit-owner.%')->orderBy('id')->pluck('event')->all())
        ->toBe(['unit-owner.room-assigned', 'unit-owner.ownership-ended']);
});

test('the database rejects overlapping ownership even when the action is bypassed', function () {
    $room = makeOwnedRoom($this->property, $this->unitOwner, 'B-10', '2026-01-01', '2026-10-14');
    $nextUnitOwner = makeUnitOwner($this->property);

    expect(fn () => DB::transaction(fn () => RoomOwnerContract::factory()->create([
        'property_id' => $this->property->id,
        'unit_owner_id' => $nextUnitOwner->id,
        'room_id' => $room->id,
        'starts_on' => '2026-10-14',
    ])))->toThrow(QueryException::class, 'room_owner_contracts_no_overlap');
    expect($room->ownerContracts()->count())->toBe(1);
});

test('another property room is refused by the action and is a 404 over HTTP', function () {
    $otherProperty = unitOwnerProperty();
    $room = Room::factory()->for($otherProperty)->create();

    $this->post($this->unitsUrl, ['room_id' => $room->id, 'starts_on' => '2026-10-14', 'share' => '62.50'])->assertNotFound();
    $result = app(AssignRoomOwner::class)($this->staff, $this->property, $this->unitOwner, $room, '2026-10-14', '62.50');

    expect($result->refusal)->not->toBeNull()->and($room->ownerContracts()->exists())->toBeFalse();
});

test('staff cannot assign a bed room, an archived room or a room to an archived unit owner', function (string $case) {
    $factory = Room::factory()->for($this->property);
    $room = match ($case) {
        'bed' => $factory->for(RoomType::factory()->for($this->property)->bed())->create(),
        'archived room' => $factory->archived()->create(),
        default => $factory->create(),
    };

    if ($case === 'archived unit owner') {
        $this->unitOwner->update(['archived_at' => now()]);
    }

    $this->post($this->unitsUrl, ['room_id' => $room->id, 'starts_on' => '2026-10-14', 'share' => '62.50'])
        ->assertRedirect($this->url)->assertInertiaFlash('toast.type', 'error');

    expect($room->ownerContracts()->exists())->toBeFalse()
        ->and(Activity::forSubject($this->unitOwner)->where('event', 'unit-owner.room-assigned')->exists())->toBeFalse();
})->with(['bed', 'archived room', 'archived unit owner']);

test('staff cannot end ownership before it starts, twice, or under another unit owner', function () {
    $room = makeOwnedRoom($this->property, $this->unitOwner, 'A-12', '2026-10-14');
    $contract = $room->ownerContracts()->sole();
    $otherUnitOwner = makeUnitOwner($this->property);

    $this->post("$this->unitsUrl/$contract->id/end", ['ends_on' => '2026-10-13'])
        ->assertInertiaFlash('toast.type', 'error');
    $this->post("$this->url/$otherUnitOwner->id/units/$contract->id/end", ['ends_on' => '2026-10-14'])->assertNotFound();
    $this->post("$this->unitsUrl/$contract->id/end", ['ends_on' => '2026-10-14'])
        ->assertInertiaFlash('toast.type', 'success');
    $this->post("$this->unitsUrl/$contract->id/end", ['ends_on' => '2026-10-15'])
        ->assertInertiaFlash('toast.type', 'error');
    expect($contract->refresh()->ends_on->toDateString())->toBe('2026-10-14')
        ->and(Activity::forSubject($this->unitOwner)->where('event', 'unit-owner.ownership-ended')->count())->toBe(1);
});
