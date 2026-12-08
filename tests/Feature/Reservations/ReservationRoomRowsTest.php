<?php

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportSection;
use App\Data\Reports\ReservationRow;
use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\DefaultRoleEnum;
use App\Enums\HousekeepingStatus;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\UnitStatus;
use App\Models\Bed;
use App\Models\BusinessDate;
use App\Models\MealPeriod;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RatePlan;
use App\Models\RatePlanInclusion;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\ReservationView;
use App\Models\Room;
use App\Models\RoomGroup;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Reports\ReservationsReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $this->property = $this->owner->property;
    PropertySetting::factory()->for($this->property)->create();
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-12']);
    $this->deluxe = RoomType::factory()->for($this->property)->create(['name' => 'Deluxe', 'position' => 1]);
    $this->suite = RoomType::factory()->for($this->property)->create(['name' => 'Suite', 'position' => 2]);
});

function rowRoom(RoomType $type, string $number, array $attributes = []): Room
{
    return Room::factory()->create(['property_id' => $type->property_id, 'room_type_id' => $type->id, 'number' => $number, ...$attributes]);
}

/**
 * A unit with nights from 12 to 15 October, in the room given on every night.
 *
 * @param  array<string, mixed>  $attributes
 */
function rowUnit(Reservation $reservation, RoomType $type, ?Room $room = null, array $attributes = []): ReservationUnit
{
    $unit = ReservationUnit::factory()->for($reservation)->withNights()->create([
        'room_type_id' => $type->id, 'arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15',
        'checked_in_at' => ($attributes['status'] ?? null) === UnitStatus::CheckedIn ? now() : null, ...$attributes,
    ]);

    if ($room !== null) {
        UnitNight::query()->where('reservation_unit_id', $unit->id)->update(['room_id' => $room->id]);
    }

    return $unit;
}

function rowReservation(Property $property, string $reference, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
{
    return Reservation::factory()->create(['property_id' => $property->id, 'reference' => $reference, 'status' => $status]);
}

/**
 * The page props, and the rows of each heading as "reference room" with "billed" when the money is on another row.
 *
 * @param  array<string, mixed>  $query
 * @return array{props: array<string, mixed>, groups: array<string, list<string>>}
 */
function listedRoomRows(array $query): array
{
    $props = [];

    test()->actingAs(test()->owner)->get(route('reservations.index', ['property' => test()->property->code, ...$query]))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

    $rows = collect($props['reservations']['data'])->keyBy('rowKey');

    return ['props' => $props, 'groups' => collect($props['groups'])->mapWithKeys(fn (array $group): array => [
        $group['label'] => array_map(function (string $key) use ($rows): string {
            $row = $rows[$key];

            return trim($row['reference'].' '.implode(',', $row['roomBox']['numbers']).($row['billedTo'] === null ? '' : " billed to {$row['billedTo']}"));
        }, $group['rowKeys']),
    ])->all()];
}

test('a booking has one row per room, with its money on the topmost row and the reference on the others', function () {
    $booking = rowReservation($this->property, 'R-1');
    rowUnit($booking, $this->suite, rowRoom($this->suite, '205'), ['adults' => 1]);
    rowUnit($booking, $this->deluxe, rowRoom($this->deluxe, '101'), ['adults' => 2, 'children' => 1]);
    rowUnit($booking, $this->deluxe, rowRoom($this->deluxe, '102'), ['adults' => 2]);

    $result = listedRoomRows(['group_by' => 'room_type']);

    expect($result['groups'])->toBe([
        'Deluxe' => ['R-1 101', 'R-1 102 billed to R-1'],
        'Suite' => ['R-1 205 billed to R-1'],
    ])
        ->and($result['props']['groups'][0]['rooms'])->toBe(['rooms' => 2, 'beds' => 0, 'adults' => 4, 'children' => 1])
        ->and($result['props']['groups'][0]['reservations'])->toBeNull()
        ->and($result['props']['reservations']['meta']['total'])->toBe(3)
        ->and($result['props']['openView']['count'])->toBe(1)
        ->and($result['props']['reservations']['data'][0])->toMatchArray(['adults' => 2, 'children' => 1, 'unitCount' => 1, 'isGroup' => true, 'roomTypes' => ['Deluxe']]);
});

test('a guest who changes rooms counts in the room of the date, the first room before arrival and the last on departure', function (string $date, array $query, string $type) {
    BusinessDate::query()->where('property_id', $this->property->id)->update(['date' => $date]);
    $unit = rowUnit(rowReservation($this->property, 'R-1', ReservationStatus::InHouse), $this->deluxe, rowRoom($this->deluxe, '101'), ['status' => UnitStatus::CheckedIn]);
    UnitNight::query()->where('reservation_unit_id', $unit->id)->where('date', '2026-10-14')->update(['room_id' => rowRoom($this->suite, '205')->id]);

    expect(array_keys(listedRoomRows(['group_by' => 'room_type', ...$query])['groups']))->toBe([$type]);
})->with([
    'before arrival' => ['2026-10-10', [], 'Deluxe'],
    'before the move' => ['2026-10-13', ['filter' => ['tab' => 'in_house']], 'Deluxe'],
    'after the move' => ['2026-10-14', ['filter' => ['tab' => 'in_house']], 'Suite'],
    'on departure' => ['2026-10-15', ['filter' => ['tab' => 'departures']], 'Suite'],
]);

test('a tab lists only the rooms it is about', function () {
    $booking = rowReservation($this->property, 'R-1');
    rowUnit($booking, $this->deluxe, rowRoom($this->deluxe, '101'));
    rowUnit($booking, $this->deluxe, rowRoom($this->deluxe, '102'), ['status' => UnitStatus::CheckedIn]);
    rowUnit($booking, $this->deluxe, rowRoom($this->deluxe, '103'), ['arrival_date' => '2026-10-13']);

    $rows = fn (array $filter): array => listedRoomRows(['group_by' => 'room_type', 'filter' => $filter])['groups']['Deluxe'];

    expect($rows(['tab' => 'arrivals']))->toBe(['R-1 101'])
        ->and($rows(['tab' => 'arrivals', 'movement' => 'all']))->toBe(['R-1 101', 'R-1 102 billed to R-1'])
        ->and($rows(['tab' => 'in_house']))->toBe(['R-1 102'])
        ->and($rows(['stay' => '2026-10-12_2026-10-12']))->toBe(['R-1 101', 'R-1 102 billed to R-1'])
        ->and($rows([]))->toHaveCount(3);
});

test('room groups follow the property order, then rooms with no group, then units with no room', function () {
    $sea = RoomGroup::factory()->for($this->property)->create(['name' => 'Sea wing', 'position' => 1]);
    $garden = RoomGroup::factory()->for($this->property)->create(['name' => 'Garden wing', 'position' => 2]);
    rowUnit(rowReservation($this->property, 'R-1'), $this->deluxe);
    rowUnit(rowReservation($this->property, 'R-2'), $this->deluxe, rowRoom($this->deluxe, '101'));
    rowUnit(rowReservation($this->property, 'R-3'), $this->deluxe, rowRoom($this->deluxe, '102', ['room_group_id' => $garden->id]));
    rowUnit(rowReservation($this->property, 'R-4'), $this->deluxe, rowRoom($this->deluxe, '103', ['room_group_id' => $sea->id]));

    expect(listedRoomRows(['group_by' => 'room_group'])['groups'])->toBe([
        'Sea wing' => ['R-4 103'],
        'Garden wing' => ['R-3 102'],
        'No room group' => ['R-2 101'],
        'No room yet' => ['R-1'],
    ]);
});

test('housekeeping groups use the status of the room, or of the bed for a bed', function () {
    $dorm = RoomType::factory()->for($this->property)->bed()->create(['name' => 'Dorm']);
    $bed = Bed::factory()->create(['room_id' => rowRoom($dorm, 'D1')->id, 'label' => 'D1-A']);
    $bed->status()->update(['status' => HousekeepingStatus::Dirty]);
    $unit = rowUnit(rowReservation($this->property, 'R-1'), $dorm);
    UnitNight::query()->where('reservation_unit_id', $unit->id)->update(['bed_id' => $bed->id]);
    rowUnit(rowReservation($this->property, 'R-2'), $this->deluxe, rowRoom($this->deluxe, '101'));
    $result = listedRoomRows(['group_by' => 'housekeeping_status']);

    expect($result['groups'])->toBe(['Clean' => ['R-2 101'], 'Dirty' => ['R-1 D1-A']])
        ->and($result['props']['groups'][1]['rooms'])->toMatchArray(['rooms' => 0, 'beds' => 1]);
});

test('a room is listed under each meal of its rate plan by start time, with its money once', function () {
    $dinner = MealPeriod::factory()->for($this->property)->create(['name' => 'Dinner', 'starts_at' => '19:00', 'ends_at' => '21:00']);
    $breakfast = MealPeriod::factory()->for($this->property)->create(['name' => 'Breakfast', 'starts_at' => '07:00', 'ends_at' => '10:00']);
    $plan = RatePlan::factory()->for($this->property)->create();
    RatePlanInclusion::factory()->for($plan)->create(['meal_period_id' => $dinner->id]);
    RatePlanInclusion::factory()->for($plan)->count(2)->create(['meal_period_id' => $breakfast->id]);
    rowUnit(rowReservation($this->property, 'R-1'), $this->deluxe, rowRoom($this->deluxe, '101'), ['rate_plan_id' => $plan->id]);
    rowUnit(rowReservation($this->property, 'R-2'), $this->deluxe, rowRoom($this->deluxe, '102'));

    expect(listedRoomRows(['group_by' => 'meal_time'])['groups'])->toBe([
        'Breakfast' => ['R-1 101'],
        'Dinner' => ['R-1 101 billed to R-1'],
        'No meals' => ['R-2 102'],
    ]);
});

test('a day use unit has its room and no meals', function () {
    $plan = RatePlan::factory()->for($this->property)->create();
    RatePlanInclusion::factory()->for($plan)->create(['meal_period_id' => MealPeriod::factory()->for($this->property)->create()->id]);
    $room = rowRoom($this->suite, '205');
    ReservationUnit::factory()->for(rowReservation($this->property, 'R-1'))->dayUse('2026-10-12', roomId: $room->id)->create(['room_type_id' => $this->suite->id, 'rate_plan_id' => $plan->id]);

    expect(listedRoomRows(['group_by' => 'meal_time', 'filter' => ['tab' => 'arrivals']])['groups'])->toBe(['No meals' => ['R-1 205']]);
});

test('cancelled units are left out, except on a reservation with no other, and never counted', function () {
    $booking = rowReservation($this->property, 'R-1');
    rowUnit($booking, $this->deluxe, rowRoom($this->deluxe, '101'));
    rowUnit($booking, $this->deluxe, null, ['status' => UnitStatus::Cancelled]);
    rowUnit(rowReservation($this->property, 'R-2', ReservationStatus::Cancelled), $this->deluxe, null, ['status' => UnitStatus::Cancelled]);
    $result = listedRoomRows(['group_by' => 'room_type']);

    expect($result['groups'])->toBe(['Deluxe' => ['R-1 101', 'R-2']])
        ->and($result['props']['groups'][0]['rooms'])->toMatchArray(['rooms' => 1, 'adults' => 1]);
});

test('room rows have pages of 24 rooms, and a group continues with its whole totals', function () {
    $booking = rowReservation($this->property, 'R-1');

    foreach (range(1, 25) as $number) {
        rowUnit($booking, $this->deluxe);
    }

    $first = listedRoomRows(['group_by' => 'room_type'])['props'];
    $second = listedRoomRows(['group_by' => 'room_type', 'page' => 2])['props'];

    expect($first['reservations']['data'])->toHaveCount(24)
        ->and($second['reservations']['data'])->toHaveCount(1)
        ->and($second['groups'][0]['isContinued'])->toBeTrue()
        ->and($second['groups'][0]['rooms']['rooms'])->toBe(25)
        ->and($second['reservations']['data'][0]['billedTo'])->toBe('R-1');
});

test('room rows list only the property, and a view can keep a room grouping', function () {
    $other = Property::factory()->create();
    rowUnit(rowReservation($other, 'R-9'), RoomType::factory()->for($other)->create());
    rowUnit(rowReservation($this->property, 'R-1'), $this->deluxe);

    $this->actingAs($this->owner)->put(route('reservations.views.screen', ['property' => $this->property->code, 'viewKey' => 'in_house']), ['filter' => ['tab' => 'in_house'], 'group_by' => 'meal_time']);

    expect(listedRoomRows(['group_by' => 'room_type'])['groups'])->toBe(['Deluxe' => ['R-1']])
        ->and(ReservationView::query()->sole()->group_by->value)->toBe('meal_time');
});

test('room rows need a constant number of queries with lazy loading prevented', function () {
    $queries = function (int $added): int {
        foreach (range(1, $added) as $ignored) {
            $booking = Reservation::factory()->create(['property_id' => $this->property->id]);
            rowUnit($booking, $this->deluxe, rowRoom($this->deluxe, fake()->unique()->numerify('R####')));
            rowUnit($booking, $this->deluxe);
        }

        Model::preventLazyLoading();
        DB::flushQueryLog();
        DB::enableQueryLog();
        listedRoomRows(['group_by' => 'room_type']);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        Model::preventLazyLoading(false);

        return $count;
    };

    listedRoomRows(['group_by' => 'room_type']);

    expect($queries(2))->toBe($queries(6));
});

test('the export lists one row per room under its group, with the money on the first room only', function () {
    $booking = rowReservation($this->property, 'R-1');
    rowUnit($booking, $this->suite, rowRoom($this->suite, '205'), ['adults' => 1]);
    rowUnit($booking, $this->deluxe, rowRoom($this->deluxe, '101'), ['adults' => 2, 'children' => 1]);
    rowUnit($booking, $this->deluxe, rowRoom($this->deluxe, '102'), ['adults' => 2]);
    $filters = new ReportFilters(from: '2026-10-12', to: '2026-10-31', reservationList: new ReservationListFiltersData(groupBy: ReservationGrouping::RoomType));
    $report = app(ReservationsReport::class);
    $rows = $report->rows($this->property, $filters);

    expect(array_map(fn (ReservationRow $row): array => [$row->group, $row->rooms, $row->units, $row->cells()['balance']], $rows))->toBe([
        ['Deluxe', '101', 'Deluxe', $rows[0]->cells()['balance']],
        ['Deluxe', '102', 'Deluxe', 'Billed to R-1'],
        ['Suite', '205', 'Suite', 'Billed to R-1'],
    ])
        ->and($rows[0]->billed_to)->toBeNull()
        ->and($rows[1]->values()['total'])->toBe('')
        ->and(array_map(fn (ReportSection $section): string => $section->title, $report->sections($rows, $filters)))->toBe([
            'Deluxe · 2 rooms · 4 adults · 1 child',
            'Suite · 1 room · 1 adult',
        ]);
});
