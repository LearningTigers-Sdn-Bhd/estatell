<?php

use App\Actions\FrontDesk\ChangeGroupDates;
use App\Actions\FrontDesk\ChangeGroupDatesResult;
use App\Actions\FrontDesk\UnitStayResult;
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
function changeGroupDates(array $setup, string $arrival, string $departure, ?array $unitIds = null, ?string $override = null): ChangeGroupDatesResult
{
    return app(ChangeGroupDates::class)($setup['actor'], $setup['reservation'], $unitIds ?? array_map(fn (ReservationUnit $unit): int => $unit->id, $setup['units']), today()->parse($arrival), today()->parse($departure), $override);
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

test('a checked-in unit refuses the whole change', function () {
    $setup = groupDatesSetup();
    [$first, $second] = $setup['units'];
    $second->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()])->save();

    $result = changeGroupDates($setup, '2026-10-15', '2026-10-18');

    expect($result->refusal)->toBe(UnitStayResult::REFUSAL_INVALID_STATUS)
        ->and($result->failedUnitId)->toBe($second->id)
        ->and(groupDatesOf($first))->toBe(['2026-10-15', '2026-10-17']);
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
