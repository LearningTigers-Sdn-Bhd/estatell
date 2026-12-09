<?php

require_once __DIR__.'/../Support/ReportSetup.php';

use App\Enums\RoomBlockReason;
use App\Models\Bed;
use App\Models\DailyRoomTypeStatistic;
use App\Models\DailyStatistic;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * Two chalets and a dorm room of four beds.
 *
 * @return array{chalet: RoomType, dorm: RoomType, rooms: list<Room>, beds: list<Bed>}
 */
function roomTypeOccupancySetup(Property $property): array
{
    $chalet = RoomType::factory()->for($property)->create(['name' => 'Chalet', 'position' => 2]);
    $dorm = RoomType::factory()->for($property)->bed()->create(['name' => 'Mixed dorm', 'position' => 1]);
    $dormRoom = Room::factory()->for($property)->create(['room_type_id' => $dorm->id]);

    return [
        'chalet' => $chalet,
        'dorm' => $dorm,
        'rooms' => Room::factory()->count(2)->for($property)->create(['room_type_id' => $chalet->id])->all(),
        'beds' => Bed::factory()->count(4)->create(['room_id' => $dormRoom->id])->all(),
    ];
}

function savedRoomTypeDay(Property $property, string $date, array $figures): void
{
    DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => $date]);

    foreach ($figures as $roomTypeId => [$available, $sold]) {
        DailyRoomTypeStatistic::factory()->create(['property_id' => $property->id, 'business_date' => $date, 'room_type_id' => $roomTypeId, 'available' => $available, 'sold' => $sold]);
    }
}

function roomTypeOccupancyUrl(Property $property, string $from, string $to): string
{
    return "/p/{$property->code}/reports/occupancy?tab=by-room-type&from={$from}&to={$to}";
}

test('closed dates add up the saved figures of each room type, private rooms before dorms, with a total for each', function () {
    [$user, $property] = reportSetup();
    [, $other] = reportSetup();
    ['chalet' => $chalet, 'dorm' => $dorm] = roomTypeOccupancySetup($property);
    $unused = RoomType::factory()->for($property)->create(['name' => 'Unused']);
    savedRoomTypeDay($property, '2026-10-08', [$chalet->id => [2, 1], $dorm->id => [4, 1], $unused->id => [0, 0]]);
    savedRoomTypeDay($property, '2026-10-09', [$chalet->id => [2, 2], $dorm->id => [4, 2]]);
    savedRoomTypeDay($other, '2026-10-09', [RoomType::factory()->for($other)->create()->id => [9, 9]]);

    $this->actingAs($user)->get(roomTypeOccupancyUrl($property, '2026-10-08', '2026-10-09'))->assertInertia(fn (Assert $page) => $page
        ->component('reports/occupancy')
        ->where('tab', 'by-room-type')
        ->where('chart', null)
        ->where('note', null)
        ->where('rows.data', [
            ['key' => $chalet->id, 'room_type' => 'Chalet', 'available' => 4, 'sold' => 3, 'pax' => 0, 'occupancy' => '75.00'],
            ['key' => $dorm->id, 'room_type' => 'Mixed dorm', 'available' => 8, 'sold' => 3, 'pax' => 0, 'occupancy' => '37.50'],
        ])
        ->where('sections.0.title', 'Private rooms')
        ->where('sections.0.totals.figures.occupancy', '75.00')
        ->where('sections.1.title', 'Shared dorms')
        ->where('sections.1.totals.figures.sold', 3)
        ->where('totals.label', 'Grand total')
        ->where('totals.figures.available', 12)
        ->where('totals.figures.occupancy', '50.00'));
});

test('a closed date from before the saved figures is estimated from the rooms, the blocks and the nights, and noted', function () {
    [$user, $property] = reportSetup();
    ['chalet' => $chalet, 'dorm' => $dorm, 'rooms' => $rooms, 'beds' => $beds] = roomTypeOccupancySetup($property);
    DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => '2026-10-07']);
    savedRoomTypeDay($property, '2026-10-08', [$chalet->id => [2, 0], $dorm->id => [4, 0]]);
    RoomBlock::factory()->create(['property_id' => $property->id, 'room_id' => $rooms[1]->id, 'reason' => RoomBlockReason::OwnerUse, 'starts_on' => '2026-10-06', 'ends_on' => '2026-10-07']);
    $units = ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $property->id]))->withNights()->checkedOut();
    $inRoom = $units->create(['room_type_id' => $chalet->id, 'arrival_date' => '2026-10-07', 'departure_date' => '2026-10-08', 'adults' => 2]);
    $inRoom->nights()->update(['room_id' => $rooms[0]->id]);
    $inBed = $units->create(['room_type_id' => $dorm->id, 'arrival_date' => '2026-10-07', 'departure_date' => '2026-10-08']);
    $inBed->nights()->update(['bed_id' => $beds[0]->id]);

    $this->actingAs($user)->get(roomTypeOccupancyUrl($property, '2026-10-06', '2026-10-08'))->assertInertia(fn (Assert $page) => $page
        ->where('note', fn (string $note) => str_contains($note, '7 Oct 2026'))
        ->where('rows.data.0.available', 3)
        ->where('rows.data.0.sold', 1)
        ->where('rows.data.0.pax', 2)
        ->where('rows.data.1.available', 8)
        ->where('rows.data.1.sold', 1)
        ->where('rows.data.1.pax', 1));
});

test('the open date is live, later dates are left out, and a night counts for the type of the room slept in', function () {
    [$user, $property] = reportSetup();
    ['chalet' => $chalet, 'rooms' => $rooms] = roomTypeOccupancySetup($property);
    $booked = RoomType::factory()->for($property)->create(['name' => 'Glamping', 'position' => 3]);
    Room::factory()->for($property)->create(['room_type_id' => $booked->id]);
    $unit = ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $property->id]))->withNights()->checkedIn()
        ->create(['room_type_id' => $booked->id, 'arrival_date' => '2026-10-10', 'departure_date' => '2026-10-13', 'adults' => 2]);
    $unit->nights()->update(['room_id' => $rooms[0]->id]);

    $this->actingAs($user)->get(roomTypeOccupancyUrl($property, '2026-10-10', '2026-10-12'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.data.0', ['key' => $chalet->id, 'room_type' => 'Chalet', 'available' => 2, 'sold' => 1, 'pax' => 2, 'occupancy' => '50.00'])
        ->where('rows.data.1', ['key' => $booked->id, 'room_type' => 'Glamping', 'available' => 1, 'sold' => 0, 'pax' => 0, 'occupancy' => '0.00'])
        ->where('totals.figures.pax', 2));
});

test('a property with one kind of room type has one total, and a bad tab opens Daily', function () {
    [$user, $property] = reportSetup();
    $chalet = RoomType::factory()->for($property)->create();
    savedRoomTypeDay($property, '2026-10-09', [$chalet->id => [5, 2]]);

    $this->actingAs($user)->get(roomTypeOccupancyUrl($property, '2026-10-09', '2026-10-09'))->assertInertia(fn (Assert $page) => $page
        ->has('sections', 1)
        ->where('sections.0.totals', null)
        ->where('totals.label', null)
        ->where('totals.figures.occupancy', '40.00'));
    $this->get("/p/{$property->code}/reports/occupancy?tab=nope")->assertInertia(fn (Assert $page) => $page->where('tab', 'daily')->has('chart.points'));
});

test('the exports have the section totals and the grand total', function () {
    [$user, $property] = reportSetup();
    ['chalet' => $chalet, 'dorm' => $dorm] = roomTypeOccupancySetup($property);
    savedRoomTypeDay($property, '2026-10-09', [$chalet->id => [2, 1], $dorm->id => [4, 1]]);
    $dates = ['from' => '2026-10-09', 'to' => '2026-10-09'];
    $captured = new stdClass;
    View::composer('pdf.report', function ($view) use ($captured): void {
        $captured->data = $view->getData();
    });

    $this->actingAs($user)->post("/p/{$property->code}/reports/occupancy-by-room-type/pdf", $dates)->assertOk();
    expect(array_column($captured->data['sections'], 'title'))->toBe(['Private rooms', 'Shared dorms']);

    $response = $this->post("/p/{$property->code}/reports/occupancy-by-room-type/spreadsheet", [...$dates, 'format' => 'csv']);
    $rows = array_map('str_getcsv', explode("\n", trim(ltrim($response->streamedContent(), "\xEF\xBB\xBF"))));

    expect(array_column($rows, 0))->toBe(['Room type', 'Chalet', 'Total', '', 'Mixed dorm', 'Total', 'Grand total'])
        ->and(array_column($rows, 2))->toBe(['Sold nights', '1', '1', '', '1', '1', '2']);
});

test('by day has private rooms and shared dorms for each date, each with its total, and the open date is live', function () {
    [$user, $property] = reportSetup();
    ['chalet' => $chalet, 'dorm' => $dorm] = roomTypeOccupancySetup($property);
    savedRoomTypeDay($property, '2026-10-09', [$chalet->id => [2, 1], $dorm->id => [4, 2]]);

    $this->actingAs($user)->get(roomTypeOccupancyUrl($property, '2026-10-09', '2026-10-10').'&group=day')->assertInertia(fn (Assert $page) => $page
        ->where('group', 'day')
        ->where('groupOptions', [
            ['value' => 'room_type', 'label' => 'Room type', 'disabled' => false],
            ['value' => 'day', 'label' => 'Day', 'disabled' => false],
            ['value' => 'month', 'label' => 'Month', 'disabled' => false],
        ])
        ->where('maxRangeDays', 62)
        ->where('rows.data.0', ['key' => "2026-10-09:{$chalet->id}", 'room_type' => 'Chalet', 'available' => 2, 'sold' => 1, 'pax' => 0, 'occupancy' => '50.00'])
        ->where('rows.data.1.key', "2026-10-09:{$dorm->id}")
        ->where('rows.data.2', ['key' => "2026-10-10:{$chalet->id}", 'room_type' => 'Chalet', 'available' => 2, 'sold' => 0, 'pax' => 0, 'occupancy' => '0.00'])
        ->where('sections.0.title', '09 Oct 2026 › Private rooms')
        ->where('sections.0.totals.figures.sold', 1)
        ->where('sections.1.title', '09 Oct 2026 › Shared dorms')
        ->where('sections.1.totals.figures.occupancy', '50.00')
        ->where('sections.2.title', '10 Oct 2026 (live) › Private rooms')
        ->where('totals.label', 'Grand total')
        ->where('totals.figures.sold', 3));
});

test('by month adds up the days of each month', function () {
    [$user, $property] = reportSetup();
    $chalet = RoomType::factory()->for($property)->create(['name' => 'Chalet']);
    savedRoomTypeDay($property, '2026-09-30', [$chalet->id => [2, 2]]);
    savedRoomTypeDay($property, '2026-10-01', [$chalet->id => [2, 1]]);
    savedRoomTypeDay($property, '2026-10-02', [$chalet->id => [2, 0]]);

    $this->actingAs($user)->get(roomTypeOccupancyUrl($property, '2026-09-30', '2026-10-02').'&group=month')->assertInertia(fn (Assert $page) => $page
        ->where('rows.data', [
            ['key' => "2026-09:{$chalet->id}", 'room_type' => 'Chalet', 'available' => 2, 'sold' => 2, 'pax' => 0, 'occupancy' => '100.00'],
            ['key' => "2026-10:{$chalet->id}", 'room_type' => 'Chalet', 'available' => 4, 'sold' => 1, 'pax' => 0, 'occupancy' => '25.00'],
        ])
        ->where('sections.0.title', 'Sep 2026')
        ->where('sections.1.title', 'Oct 2026')
        ->where('sections.1.totals.figures.available', 4)
        ->where('totals.label', 'Grand total')
        ->where('totals.figures.occupancy', '50.00'));
});

test('by day takes at most 62 days, and a longer range shows Day but does not let it be picked', function () {
    [$user, $property] = reportSetup();

    $this->actingAs($user)->get(roomTypeOccupancyUrl($property, '2026-08-01', '2026-10-01').'&group=day')->assertOk();
    $this->get(roomTypeOccupancyUrl($property, '2026-08-01', '2026-10-02').'&group=day')->assertSessionHasErrors(['to' => 'Pick at most 62 days.']);
    $this->get(roomTypeOccupancyUrl($property, '2026-08-01', '2026-10-02'))->assertInertia(fn (Assert $page) => $page
        ->where('group', 'room_type')
        ->where('maxRangeDays', 366)
        ->where('groupOptions.1.disabled', true));
});
