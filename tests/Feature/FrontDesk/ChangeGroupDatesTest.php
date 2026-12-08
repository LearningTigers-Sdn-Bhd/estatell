<?php

use App\Actions\FrontDesk\ChangeGroupDates;
use App\Actions\FrontDesk\ChangeGroupDatesResult;
use App\Actions\FrontDesk\UnitStayResult;
use App\Enums\PermissionEnum;
use App\Enums\UnitStatus;
use App\Models\BusinessDate;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Reservations\ReservationRefusals;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * A live property with an open business date (2026-10-14), a room type with three rooms, a 120.00 rate for 14 nights,
 * and a group of two Confirmed units (15–17 Oct, 100.00 a night) in the first two rooms.
 *
 * @return array{property: Property, actor: User, reservation: Reservation, units: list<ReservationUnit>, roomType: RoomType, plan: RatePlan, rooms: Collection<int, Room>}
 */
function groupDatesSetup(): array
{
    $property = Property::factory()->live()->create();
    PropertySetting::factory()->for($property)->create();
    BusinessDate::factory()->create(['property_id' => $property->id]);
    $roomType = RoomType::factory()->for($property)->create();
    $rooms = Room::factory()->count(3)->for($property)->create(['room_type_id' => $roomType->id]);
    $plan = RatePlan::factory()->for($property)->create();
    $plan->roomTypes()->attach($roomType);

    for ($day = 0; $day < 14; $day++) {
        Rate::factory()->create(['rate_plan_id' => $plan->id, 'room_type_id' => $roomType->id, 'date' => today()->addDays($day)->toDateString(), 'amount' => '120.00']);
    }

    $setup = ['property' => $property, 'actor' => User::factory()->create(['property_id' => $property->id]), 'reservation' => Reservation::factory()->create(['property_id' => $property->id]), 'roomType' => $roomType, 'plan' => $plan, 'rooms' => $rooms];

    return [...$setup, 'units' => [
        groupDatesUnit($setup, $setup['reservation'], $rooms[0], '2026-10-15', '2026-10-17'),
        groupDatesUnit($setup, $setup['reservation'], $rooms[1], '2026-10-15', '2026-10-17'),
    ]];
}

/**
 * @param  array{roomType: RoomType, plan: RatePlan}  $setup
 */
function groupDatesUnit(array $setup, Reservation $reservation, Room $room, string $arrival, string $departure): ReservationUnit
{
    $unit = ReservationUnit::factory()->for($reservation)->withNights()->create([
        'room_type_id' => $setup['roomType']->id,
        'rate_plan_id' => $setup['plan']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]);
    $unit->nights()->update(['room_id' => $room->id]);

    return $unit;
}

/**
 * @param  array{actor: User, reservation: Reservation, units: list<ReservationUnit>}  $setup
 * @param  list<int>|null  $unitIds
 */
function changeGroupDates(array $setup, ?string $arrival, string $departure, ?array $unitIds = null, ?string $override = null): ChangeGroupDatesResult
{
    return app(ChangeGroupDates::class)($setup['actor'], $setup['reservation'], $unitIds ?? array_map(fn (ReservationUnit $unit): int => $unit->id, $setup['units']), $arrival === null ? null : today()->parse($arrival), today()->parse($departure), $override);
}

/**
 * @return array{string, string}
 */
function groupDatesOf(ReservationUnit $unit): array
{
    $fresh = $unit->fresh();

    return [$fresh->arrival_date->toDateString(), $fresh->departure_date->toDateString()];
}

test('every picked unit gets the dates, keeps its room and has its own log entry', function () {
    $setup = groupDatesSetup();

    $result = changeGroupDates($setup, '2026-10-20', '2026-10-22');

    expect($result->isRefused())->toBeFalse()
        ->and($result->changed)->toBe(2)
        ->and($result->unassignedUnits)->toBe(0)
        ->and((string) $result->previousTotal->getAmount())->toBe('400.00')
        ->and((string) $result->newTotal->getAmount())->toBe('480.00')
        ->and(Activity::query()->where('event', 'reservation.unit_dates_changed')->count())->toBe(2);

    foreach ($setup['units'] as $index => $unit) {
        expect(groupDatesOf($unit))->toBe(['2026-10-20', '2026-10-22'])
            ->and($unit->nights()->pluck('room_id')->unique()->all())->toBe([$setup['rooms'][$index]->id]);
    }
});

test('a unit that is not picked keeps its dates', function () {
    $setup = groupDatesSetup();
    [$picked, $other] = $setup['units'];

    expect(changeGroupDates($setup, '2026-10-20', '2026-10-22', [$picked->id])->changed)->toBe(1)
        ->and(groupDatesOf($picked))->toBe(['2026-10-20', '2026-10-22'])
        ->and(groupDatesOf($other))->toBe(['2026-10-15', '2026-10-17']);
});

test('too few free rooms for the whole group moves no unit and names the one that failed', function () {
    $setup = groupDatesSetup();
    $elsewhere = Reservation::factory()->create(['property_id' => $setup['property']->id]);
    groupDatesUnit($setup, $elsewhere, $setup['rooms'][1], '2026-10-20', '2026-10-22');
    groupDatesUnit($setup, $elsewhere, $setup['rooms'][2], '2026-10-20', '2026-10-22');
    [$first, $second] = $setup['units'];

    $result = changeGroupDates($setup, '2026-10-20', '2026-10-22');

    expect($result->refusal)->toBe(UnitStayResult::REFUSAL_NOT_AVAILABLE)
        ->and($result->failedUnitId)->toBe($second->id)
        ->and($result->failedUnit)->toBe($setup['roomType']->name.' · '.$setup['rooms'][1]->number)
        ->and(groupDatesOf($first))->toBe(['2026-10-15', '2026-10-17'])
        ->and($first->nights()->pluck('room_id')->unique()->all())->toBe([$setup['rooms'][0]->id])
        ->and(Activity::query()->where('event', 'reservation.unit_dates_changed')->exists())->toBeFalse();
});

test('a unit whose room is taken still moves and is counted', function () {
    $setup = groupDatesSetup();
    groupDatesUnit($setup, Reservation::factory()->create(['property_id' => $setup['property']->id]), $setup['rooms'][1], '2026-10-20', '2026-10-22');

    $result = changeGroupDates($setup, '2026-10-20', '2026-10-22');

    expect($result->changed)->toBe(2)
        ->and($result->unassignedUnits)->toBe(1)
        ->and($setup['units'][1]->nights()->whereNull('room_id')->count())->toBe(2);
});

test('a new arrival with a checked-in unit refuses the whole change', function () {
    $setup = groupDatesSetup();
    [$first, $second] = $setup['units'];
    $second->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();

    $result = changeGroupDates($setup, '2026-10-16', '2026-10-18');

    expect($result->refusal)->toBe(UnitStayResult::REFUSAL_ARRIVAL_LOCKED)
        ->and($result->failedUnitId)->toBe($second->id)
        ->and(groupDatesOf($first))->toBe(['2026-10-15', '2026-10-17']);
});

/**
 * The group with its second unit in house since 2026-10-13, leaving on 2026-10-16.
 *
 * @return array{property: Property, actor: User, reservation: Reservation, units: list<ReservationUnit>, roomType: RoomType, plan: RatePlan, rooms: Collection<int, Room>}
 */
function groupDatesInHouseSetup(): array
{
    $setup = groupDatesSetup();
    $inHouse = groupDatesUnit($setup, $setup['reservation'], $setup['rooms'][2], '2026-10-13', '2026-10-16');
    $inHouse->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDay()])->save();

    return [...$setup, 'units' => [$setup['units'][0], $inHouse]];
}

test('checked-in and confirmed units get one departure and each keeps its own arrival and room', function () {
    $setup = groupDatesInHouseSetup();
    [$confirmed, $inHouse] = $setup['units'];

    $this->actingAs(groupDatesStaff($setup))
        ->postJson(groupDatesUrl($setup, 'dates/preview'), [...groupDatesPayload($setup, departure: '2026-10-18'), 'arrival_date' => '', 'keep_arrival' => '1'])
        ->assertOk()
        ->assertJsonPath('nights', null)
        ->assertJsonPath('previousTotal', '500.00')
        ->assertJsonPath('newTotal', '860.00')
        ->assertJsonPath('lines.0.error', null)
        ->assertJsonPath('lines.1.error', null)
        ->assertJsonPath('lines.1.needsRoom', false);

    $this->put(groupDatesUrl($setup), [...groupDatesPayload($setup, departure: '2026-10-18'), 'arrival_date' => '', 'keep_arrival' => true])
        ->assertSessionHasNoErrors();

    expect(groupDatesOf($confirmed))->toBe(['2026-10-15', '2026-10-18'])
        ->and(groupDatesOf($inHouse))->toBe(['2026-10-13', '2026-10-18'])
        ->and($inHouse->nights()->pluck('room_id')->unique()->all())->toBe([$setup['rooms'][2]->id])
        ->and((string) $inHouse->nights()->sum('amount'))->toBe('540.00');
});

test('a checked-in unit that would leave earlier refuses the whole change, in the preview and the save', function () {
    $setup = groupDatesInHouseSetup();
    [$confirmed, $inHouse] = $setup['units'];
    $inHouse->forceFill(['departure_date' => '2026-10-19'])->save();

    $this->actingAs(groupDatesStaff($setup))
        ->postJson(groupDatesUrl($setup, 'dates/preview'), [...groupDatesPayload($setup, departure: '2026-10-18'), 'keep_arrival' => '1'])
        ->assertJsonPath('lines.0.error', null)
        ->assertJsonPath('lines.1.error', 'Checked-in guests can only stay longer here. To leave earlier, change one unit at a time, because a fee can apply.');

    $result = changeGroupDates($setup, null, '2026-10-18');

    expect($result->refusal)->toBe(ChangeGroupDatesResult::REFUSAL_SHORTER_IN_HOUSE)
        ->and($result->failedUnitId)->toBe($inHouse->id)
        ->and(groupDatesOf($confirmed))->toBe(['2026-10-15', '2026-10-17']);
});

test('an overdue checked-in unit cannot get a departure before the business date, in the preview and the save', function () {
    $setup = groupDatesSetup();
    $overdue = groupDatesUnit($setup, $setup['reservation'], $setup['rooms'][2], '2026-10-10', '2026-10-12');
    $overdue->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDays(4)])->save();
    $setup['units'] = [$overdue];
    $payload = [...groupDatesPayload($setup, departure: '2026-10-13'), 'keep_arrival' => '1'];

    $this->actingAs(groupDatesStaff($setup))
        ->postJson(groupDatesUrl($setup, 'dates/preview'), $payload)
        ->assertOk()
        ->assertJsonPath('lines.0.error', 'Departure cannot be before the business date.');

    $this->put(groupDatesUrl($setup), $payload)
        ->assertSessionHasErrors(['departure_date' => $setup['roomType']->name.' · '.$setup['rooms'][2]->number.': Departure cannot be before the business date.']);

    expect(groupDatesOf($overdue))->toBe(['2026-10-10', '2026-10-12']);
});

test('a date error names the unit only when it is about that unit', function () {
    $setup = groupDatesSetup();
    $this->actingAs(groupDatesStaff($setup))
        ->put(groupDatesUrl($setup), groupDatesPayload($setup, '2026-10-13', '2026-10-16'))
        ->assertSessionHasErrors(['arrival_date' => 'Arrival cannot be before the business date.']);

    $setup['units'][1]->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();

    $this->put(groupDatesUrl($setup), groupDatesPayload($setup))
        ->assertSessionHasErrors(['arrival_date' => $setup['roomType']->name.' · '.$setup['rooms'][1]->number.': Arrival cannot change once the guest is in the house.']);
});

test('the arrival is required unless the units keep their own', function () {
    $setup = groupDatesSetup();

    $this->actingAs(groupDatesStaff($setup))
        ->put(groupDatesUrl($setup), [...groupDatesPayload($setup), 'arrival_date' => ''])
        ->assertSessionHasErrors('arrival_date');
});

test('a unit already on the dates is skipped, and a change that moves no unit is refused', function () {
    $setup = groupDatesSetup();
    changeGroupDates($setup, '2026-10-20', '2026-10-22', [$setup['units'][0]->id]);

    expect(changeGroupDates($setup, '2026-10-20', '2026-10-22')->changed)->toBe(1)
        ->and(changeGroupDates($setup, '2026-10-20', '2026-10-22')->refusal)->toBe(UnitStayResult::REFUSAL_DATES_UNCHANGED);
});

test('a restricted date needs an override reason', function () {
    $setup = groupDatesSetup();
    Rate::query()->where('date', '2026-10-20')->update(['closed_to_arrival' => true]);

    expect(changeGroupDates($setup, '2026-10-20', '2026-10-22')->refusal)->toBe(UnitStayResult::REFUSAL_RESTRICTED)
        ->and(changeGroupDates($setup, '2026-10-20', '2026-10-22', override: 'Regular group')->changed)->toBe(2);
});

test('units of another reservation are ignored and none left is refused', function () {
    $setup = groupDatesSetup();
    $foreign = groupDatesUnit($setup, Reservation::factory()->create(['property_id' => $setup['property']->id]), $setup['rooms'][2], '2026-10-15', '2026-10-17');

    expect(changeGroupDates($setup, '2026-10-20', '2026-10-22', [$foreign->id])->refusal)->toBe(ChangeGroupDatesResult::REFUSAL_NO_UNITS)
        ->and(groupDatesOf($foreign))->toBe(['2026-10-15', '2026-10-17']);
});

/**
 * @param  array{property: Property, reservation: Reservation}  $setup
 */
function groupDatesUrl(array $setup, string $path = 'dates'): string
{
    return "/p/{$setup['property']->code}/reservations/{$setup['reservation']->id}/{$path}";
}

/**
 * @param  array{units: list<ReservationUnit>}  $setup
 * @return array{unit_ids: list<int>, arrival_date: string, departure_date: string}
 */
function groupDatesPayload(array $setup, string $arrival = '2026-10-20', string $departure = '2026-10-22'): array
{
    return ['unit_ids' => array_map(fn (ReservationUnit $unit): int => $unit->id, $setup['units']), 'arrival_date' => $arrival, 'departure_date' => $departure];
}

/**
 * @param  array{property: Property}  $setup
 * @param  list<PermissionEnum>  $permissions
 */
function groupDatesStaff(array $setup, array $permissions = [PermissionEnum::ReservationsView, PermissionEnum::ReservationsManage]): User
{
    return User::factory()->for($setup['property'])->withPermissions($permissions)->create();
}

test('the preview adds up the units, names the one that needs a room and writes nothing', function () {
    $setup = groupDatesSetup();
    groupDatesUnit($setup, Reservation::factory()->create(['property_id' => $setup['property']->id]), $setup['rooms'][1], '2026-10-20', '2026-10-22');

    $this->actingAs(groupDatesStaff($setup))
        ->postJson(groupDatesUrl($setup, 'dates/preview'), groupDatesPayload($setup))
        ->assertOk()
        ->assertJsonPath('error', null)
        ->assertJsonPath('nights', 2)
        ->assertJsonPath('previousTotal', '400.00')
        ->assertJsonPath('newTotal', '480.00')
        ->assertJsonPath('difference', '80.00')
        ->assertJsonPath('lines.0.needsRoom', false)
        ->assertJsonPath('lines.1.needsRoom', true)
        ->assertJsonPath('lines.1.label', $setup['roomType']->name.' · '.$setup['rooms'][1]->number)
        ->assertJsonPath('lines.1.error', null);

    expect(groupDatesOf($setup['units'][0]))->toBe(['2026-10-15', '2026-10-17']);
});

test('the preview counts the rooms left over the units together', function () {
    $setup = groupDatesSetup();
    $elsewhere = Reservation::factory()->create(['property_id' => $setup['property']->id]);
    groupDatesUnit($setup, $elsewhere, $setup['rooms'][1], '2026-10-20', '2026-10-22');
    groupDatesUnit($setup, $elsewhere, $setup['rooms'][2], '2026-10-20', '2026-10-22');

    $this->actingAs(groupDatesStaff($setup))
        ->postJson(groupDatesUrl($setup, 'dates/preview'), groupDatesPayload($setup))
        ->assertOk()
        ->assertJsonPath('lines.0.error', null)
        ->assertJsonPath('lines.1.error', 'No unit of this room type is free for these dates.')
        ->assertJsonPath('newTotal', null);
});

test('two units that had the same room on other dates cannot both keep it, in the preview and the save', function () {
    $setup = groupDatesSetup();
    $later = groupDatesUnit($setup, $setup['reservation'], $setup['rooms'][0], '2026-10-17', '2026-10-19');
    $setup['units'] = [$setup['units'][0], $later];

    $this->actingAs(groupDatesStaff($setup))
        ->postJson(groupDatesUrl($setup, 'dates/preview'), groupDatesPayload($setup))
        ->assertOk()
        ->assertJsonPath('lines.0.needsRoom', false)
        ->assertJsonPath('lines.1.needsRoom', true);

    expect(changeGroupDates($setup, '2026-10-20', '2026-10-22')->unassignedUnits)->toBe(1)
        ->and($later->nights()->whereNull('room_id')->count())->toBe(2);
});

test('the preview marks a checked-in unit, a unit already on the dates and a restriction', function () {
    $setup = groupDatesSetup();
    $setup['units'][] = groupDatesUnit($setup, $setup['reservation'], $setup['rooms'][2], '2026-10-20', '2026-10-22');
    $setup['units'][1]->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();
    Rate::query()->where('date', '2026-10-20')->update(['closed_to_arrival' => true]);

    $this->actingAs(groupDatesStaff($setup))
        ->postJson(groupDatesUrl($setup, 'dates/preview'), groupDatesPayload($setup))
        ->assertOk()
        ->assertJsonPath('restricted', true)
        ->assertJsonPath('lines.0.restricted', true)
        ->assertJsonPath('lines.1.error', 'Arrival cannot change once the guest is in the house.')
        ->assertJsonPath('lines.2.unchanged', true);
});

test('the preview refuses a departure that is not after the arrival', function () {
    $setup = groupDatesSetup();

    $this->actingAs(groupDatesStaff($setup))
        ->postJson(groupDatesUrl($setup, 'dates/preview'), groupDatesPayload($setup, '2026-10-20', '2026-10-20'))
        ->assertOk()
        ->assertJsonPath('error', 'Departure must be after arrival.');
});

test('the route changes the units and the toast counts them', function () {
    $setup = groupDatesSetup();

    $this->actingAs(groupDatesStaff($setup))
        ->put(groupDatesUrl($setup), groupDatesPayload($setup))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Dates changed on 2 units.');

    expect(groupDatesOf($setup['units'][1]))->toBe(['2026-10-20', '2026-10-22']);
});

test('the route names the refused unit and drops the override reason of a user without the permission', function () {
    $setup = groupDatesSetup();
    Rate::query()->where('date', '2026-10-20')->update(['closed_to_arrival' => true]);
    $payload = [...groupDatesPayload($setup), 'restriction_override_reason' => 'Regular group'];

    $this->actingAs(groupDatesStaff($setup))
        ->put(groupDatesUrl($setup), $payload)
        ->assertSessionHasErrors([ReservationRefusals::FORM => $setup['roomType']->name.' · '.$setup['rooms'][0]->number.': The new nights break a rate restriction, for example a minimum stay. Ask someone who may book past restrictions.']);

    expect(groupDatesOf($setup['units'][0]))->toBe(['2026-10-15', '2026-10-17']);

    $this->actingAs(groupDatesStaff($setup, [PermissionEnum::ReservationsView, PermissionEnum::ReservationsManage, PermissionEnum::RatesOverrideRestrictions]))
        ->put(groupDatesUrl($setup), $payload)
        ->assertSessionHasNoErrors();

    expect(groupDatesOf($setup['units'][0]))->toBe(['2026-10-20', '2026-10-22']);
});

test('the routes need reservations.manage and a reservation of the property', function () {
    $setup = groupDatesSetup();
    $other = groupDatesSetup();
    $viewer = groupDatesStaff($setup, [PermissionEnum::ReservationsView]);

    $this->actingAs($viewer)->put(groupDatesUrl($setup), groupDatesPayload($setup))->assertForbidden();
    $this->actingAs($viewer)->postJson(groupDatesUrl($setup, 'dates/preview'), groupDatesPayload($setup))->assertForbidden();
    $this->actingAs(groupDatesStaff($setup))
        ->put(groupDatesUrl(['property' => $setup['property'], 'reservation' => $other['reservation']]), groupDatesPayload($other))
        ->assertNotFound();
});
