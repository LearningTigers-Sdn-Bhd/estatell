<?php

require_once __DIR__.'/../Support/ReportSetup.php';

use App\Enums\DefaultRoleEnum;
use App\Enums\MealType;
use App\Enums\SystemTransactionCode;
use App\Models\DailyStatistic;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\MealPeriod;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RatePlanInclusion;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\TransactionCode;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * @param  array<string, mixed>  $attributes
 */
function occupancySnapshot(Property $property, string $date, array $attributes = []): DailyStatistic
{
    return DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => $date, ...$attributes]);
}

function occupancyUrl(Property $property, string $query = ''): string
{
    return "/p/{$property->code}/reports/occupancy".$query;
}

test('the page needs reports.view and is scoped to the property', function () {
    [$front, $frontProperty] = reportSetup(DefaultRoleEnum::FrontDesk);
    [$manager, $own] = reportSetup();
    [, $other] = reportSetup();
    occupancySnapshot($own, '2026-10-09');
    occupancySnapshot($other, '2026-10-08');

    $this->actingAs($front)->get(occupancyUrl($frontProperty))->assertForbidden();
    $this->actingAs($manager)->get(occupancyUrl($other))->assertNotFound();
    $this->actingAs($manager)->get(occupancyUrl($own, '?from=2026-10-01&to=2026-10-09'))->assertInertia(fn (Assert $page) => $page
        ->component('reports/occupancy')
        ->where('maxRangeDays', 366)
        ->where('sort', 'date')
        ->has('layout.columns', 24)
        ->where('rows.meta.total', 1)
        ->where('rows.data.0.key', '2026-10-09'));
});

test('closed dates read the snapshot with the room revenue of the ledger, bed and room units together', function () {
    [$user, $property] = reportSetup();
    occupancySnapshot($property, '2026-10-08', ['rooms_available' => 8, 'rooms_sold' => 3, 'beds_available' => 4, 'beds_sold' => 1, 'occupancy' => '33.33', 'adr' => '75.00', 'revpar' => '25.00', 'arrivals' => 2, 'departures' => 1, 'no_shows' => 1, 'in_house_guests' => 5]);
    $room = TransactionCode::factory()->for($property)->system(SystemTransactionCode::RoomRevenue)->create();
    $folio = Folio::factory()->create(['property_id' => $property->id]);
    FolioLine::factory()->create(['folio_id' => $folio->id, 'transaction_code_id' => $room->id, 'amount' => '300.00', 'unit_amount' => '300.00', 'posting_date' => '2026-10-08']);

    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-10-08&to=2026-10-09'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.meta.total', 1)
        ->where('rows.data.0.key', '2026-10-08')
        ->where('rows.data.0.live', false)
        ->where('rows.data.0.available', 12)
        ->where('rows.data.0.sold', 4)
        ->where('rows.data.0.occupancy', '33.33')
        ->where('rows.data.0.adr', '75.00')
        ->where('rows.data.0.revpar', '25.00')
        ->where('rows.data.0.revenue', '300.00')
        ->where('rows.data.0.arrivals', 2)
        ->where('rows.data.0.noshows', 1)
        ->where('rows.data.0.guests', 5));
});

test('the open date is worked out live and flagged, and later dates are left out', function () {
    [$user, $property] = reportSetup();
    $roomType = RoomType::factory()->for($property)->create();
    Room::factory()->count(4)->for($property)->create(['room_type_id' => $roomType->id]);
    $unit = ReservationUnit::factory()
        ->for(Reservation::factory()->create(['property_id' => $property->id]))
        ->withNights()
        ->checkedIn()
        ->create(['room_type_id' => $roomType->id, 'arrival_date' => '2026-10-10', 'departure_date' => '2026-10-11']);
    $unit->nights()->update(['room_id' => Room::query()->where('property_id', $property->id)->first()->id]);
    occupancySnapshot($property, '2026-10-09');
    occupancySnapshot($property, '2026-10-10', ['rooms_sold' => 9, 'rooms_available' => 9]);
    occupancySnapshot($property, '2026-10-11');

    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-10-09&to=2026-10-12'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.meta.total', 2)
        ->where('rows.data.0.live', false)
        ->where('rows.data.1.key', '2026-10-10')
        ->where('rows.data.1.live', true)
        ->where('rows.data.1.available', 4)
        ->where('rows.data.1.sold', 1)
        ->where('rows.data.1.occupancy', '25.00'));
});

test('a closed date without a snapshot is left out', function () {
    [$user, $property] = reportSetup();
    occupancySnapshot($property, '2026-10-07');

    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-10-05&to=2026-10-08'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.meta.total', 1)
        ->where('rows.data.0.key', '2026-10-07'));
});

test('the totals add the counts and work the ratios out again from the sums', function () {
    [$user, $property] = reportSetup();
    $room = TransactionCode::factory()->for($property)->system(SystemTransactionCode::RoomRevenue)->create();
    $folio = Folio::factory()->create(['property_id' => $property->id]);
    occupancySnapshot($property, '2026-10-07', ['rooms_available' => 10, 'rooms_sold' => 10, 'arrivals' => 4, 'departures' => 1, 'no_shows' => 1]);
    occupancySnapshot($property, '2026-10-08', ['rooms_available' => 10, 'rooms_sold' => 0, 'arrivals' => 1, 'departures' => 3, 'no_shows' => 0]);
    FolioLine::factory()->create(['folio_id' => $folio->id, 'transaction_code_id' => $room->id, 'amount' => '1000.00', 'unit_amount' => '1000.00', 'posting_date' => '2026-10-07']);
    FolioLine::factory()->create(['folio_id' => $folio->id, 'transaction_code_id' => $room->id, 'amount' => '234.00', 'unit_amount' => '234.00', 'posting_date' => '2026-10-08']);

    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-10-07&to=2026-10-08'))->assertInertia(fn (Assert $page) => $page
        ->where('totals.figures.available', 20)
        ->where('totals.figures.sold', 10)
        ->where('totals.figures.occupancy', '50.00')
        ->where('totals.figures.revenue', '1234.00')
        ->where('totals.figures.adr', '123.40')
        ->where('totals.figures.revpar', '61.70')
        ->where('totals.figures.arrivals', 5)
        ->where('totals.figures.departures', 4)
        ->where('totals.figures.noshows', 1)
        ->where('totals.figures.guests', null));
});

test('day use is shown apart and summed, and occupancy, ADR and RevPAR ignore it', function () {
    [$user, $property] = reportSetup();
    occupancySnapshot($property, '2026-10-08', ['rooms_available' => 10, 'rooms_sold' => 5, 'occupancy' => '50.00', 'adr' => '100.00', 'day_use_sold' => 2, 'day_use_revenue' => '190.00']);
    occupancySnapshot($property, '2026-10-09', ['rooms_available' => 10, 'rooms_sold' => 0, 'occupancy' => '0.00', 'adr' => '0.00', 'day_use_sold' => 1, 'day_use_revenue' => '60.50']);

    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-10-08&to=2026-10-09'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.data.0.day_use_sold', 2)
        ->where('rows.data.0.day_use_revenue', '190.00')
        ->where('rows.data.0.occupancy', '50.00')
        ->where('totals.figures.day_use_sold', 3)
        ->where('totals.figures.day_use_revenue', '250.50')
        ->where('totals.figures.occupancy', '25.00'));
});

test('the PDF and CSV end with the total row, and the selection totals only the selected dates', function () {
    [$user, $property] = reportSetup();
    occupancySnapshot($property, '2026-10-07', ['rooms_available' => 10, 'rooms_sold' => 5, 'arrivals' => 2]);
    occupancySnapshot($property, '2026-10-08', ['rooms_available' => 10, 'rooms_sold' => 10, 'arrivals' => 3]);
    $base = ['from' => '2026-10-07', 'to' => '2026-10-08', 'rowKeys' => ['2026-10-08']];
    $captured = new stdClass;
    View::composer('pdf.report', function ($view) use ($captured): void {
        $captured->data = $view->getData();
    });

    $this->actingAs($user)->post("/p/{$property->code}/reports/occupancy/pdf", $base)->assertOk();
    expect($captured->data['rows'])->toHaveCount(1)
        ->and($captured->data['totals']->figures['sold'])->toBe(10)
        ->and($captured->data['totals']->figures['occupancy'])->toBe('100.00');

    $response = $this->actingAs($user)->post("/p/{$property->code}/reports/occupancy/spreadsheet", [...$base, 'format' => 'csv']);
    $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", ltrim($response->streamedContent(), "\xEF\xBB\xBF")))));

    expect($rows)->toHaveCount(3)
        ->and($rows[1][0])->toBe('2026-10-08')
        ->and($rows[2][0])->toBe('Total')
        ->and($rows[2][array_search('Rooms sold', $rows[0], true)])->toBe('10')
        ->and($rows[2][array_search('Occupancy %', $rows[0], true)])->toBe('100');
});

test('the chart has a bar per day of the whole range, and per month past 62 days with the month\'s totals', function () {
    [$user, $property] = reportSetup();
    occupancySnapshot($property, '2026-08-20', ['rooms_available' => 10, 'rooms_sold' => 2, 'occupancy' => '20.00']);
    occupancySnapshot($property, '2026-10-08', ['rooms_available' => 10, 'rooms_sold' => 10, 'occupancy' => '100.00']);
    occupancySnapshot($property, '2026-10-09', ['rooms_available' => 10, 'rooms_sold' => 0, 'occupancy' => '0.00']);

    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-10-08&to=2026-10-10'))->assertInertia(fn (Assert $page) => $page
        ->where('chart.step', 'day')
        ->where('chart.points', fn ($points) => collect($points)->map(fn ($point) => [$point['date'], $point['basis'], $point['occupancy']])->all() === [
            ['2026-10-08', 'actual', '100.00'],
            ['2026-10-09', 'actual', '0.00'],
            ['2026-10-10', 'today', '0.00'],
        ]));

    $october = null;
    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-10-01&to=2026-10-10'))->assertInertia(function (Assert $page) use (&$october) {
        $october = $page->toArray()['props']['totals']['figures'];
    });

    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-08-01&to=2026-10-10'))->assertInertia(fn (Assert $page) => $page
        ->where('chart.step', 'month')
        ->has('chart.points', 2)
        ->where('chart.points.0', ['date' => '2026-08', 'basis' => 'actual', 'occupancy' => '20.00', 'adr' => '0.00', 'revpar' => '0.00', 'revenue' => '0.00'])
        ->where('chart.points.1.date', '2026-10')
        ->where('chart.points.1.basis', 'today')
        ->where('chart.points.1.occupancy', $october['occupancy'])
        ->where('chart.points.1.adr', $october['adr'])
        ->where('chart.points.1.revenue', $october['revenue']));
});

test('a property with private rooms and dorms sees the occupancy of each beside the combined one', function () {
    [$user, $property] = reportSetup();
    RoomType::factory()->for($property)->create();
    RoomType::factory()->for($property)->bed()->create();
    occupancySnapshot($property, '2026-10-08', ['rooms_available' => 8, 'rooms_sold' => 2, 'beds_available' => 4, 'beds_sold' => 3, 'occupancy' => '41.67']);
    occupancySnapshot($property, '2026-10-09', ['rooms_available' => 8, 'rooms_sold' => 4, 'beds_available' => 0, 'beds_sold' => 0, 'occupancy' => '50.00']);

    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-10-08&to=2026-10-09'))->assertInertia(fn (Assert $page) => $page
        ->where('layout.columns', fn ($columns) => collect($columns)->where('visible', true)->pluck('key')->intersect(['private_occupancy', 'dorm_occupancy', 'occupancy'])->values()->all() === ['private_occupancy', 'dorm_occupancy', 'occupancy'])
        ->where('rows.data.0.private_occupancy', '25.00')
        ->where('rows.data.0.dorm_occupancy', '75.00')
        ->where('rows.data.0.occupancy', '41.67')
        ->where('rows.data.1.dorm_occupancy', null)
        ->where('totals.figures.private_occupancy', '37.50')
        ->where('totals.figures.dorm_occupancy', '75.00')
        ->where('totals.figures.occupancy', '45.00'));
});

test('a property with one kind of room type has no private and dorm columns', function (bool $sellsBeds) {
    [$user, $property] = reportSetup();
    RoomType::factory()->for($property)->when($sellsBeds, fn ($factory) => $factory->bed())->count(2)->create();

    $this->actingAs($user)->get(occupancyUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('layout.columns', fn ($columns) => collect($columns)->pluck('key')->intersect(['private_occupancy', 'dorm_occupancy'])->isEmpty()));
})->with(['private rooms only' => false, 'dorms only' => true]);

test('the guests of a date split into check-in and staying on, private and dorm, and by meal', function () {
    [$user, $property] = reportSetup();
    $private = RoomType::factory()->for($property)->create();
    $dorm = RoomType::factory()->for($property)->bed()->create();
    $roomOnly = RatePlan::factory()->for($property)->create();
    $withBreakfast = RatePlan::factory()->for($property)->create();
    $withDinner = RatePlan::factory()->for($property)->create();
    RatePlanInclusion::factory()->create(['rate_plan_id' => $withBreakfast->id, 'meal_period_id' => MealPeriod::factory()->for($property)->create(['name' => 'Sarapan', 'meal_type' => MealType::Breakfast, 'starts_at' => '07:00', 'ends_at' => '10:00'])->id]);
    RatePlanInclusion::factory()->create(['rate_plan_id' => $withBreakfast->id, 'meal_period_id' => MealPeriod::factory()->for($property)->create(['meal_type' => MealType::Breakfast, 'starts_at' => '10:30', 'ends_at' => '11:30'])->id]);
    RatePlanInclusion::factory()->create(['rate_plan_id' => $withDinner->id, 'meal_period_id' => MealPeriod::factory()->for($property)->create(['meal_type' => MealType::Dinner, 'starts_at' => '19:00', 'ends_at' => '22:00'])->id]);
    RatePlanInclusion::factory()->create(['rate_plan_id' => $withDinner->id, 'meal_period_id' => MealPeriod::factory()->for($property)->create(['meal_type' => MealType::Lunch, 'starts_at' => '12:00', 'ends_at' => '14:00'])->id]);
    RatePlanInclusion::factory()->create(['rate_plan_id' => $roomOnly->id, 'meal_period_id' => MealPeriod::factory()->for($property)->create(['name' => 'Hi-tea', 'meal_type' => MealType::Other, 'starts_at' => '08:00', 'ends_at' => '09:00'])->id]);
    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $units = ReservationUnit::factory()->for($reservation)->withNights();

    $units->checkedOut()->create(['room_type_id' => $private->id, 'rate_plan_id' => $withBreakfast->id, 'arrival_date' => '2026-10-07', 'departure_date' => '2026-10-09', 'adults' => 2, 'children' => 1]);
    $units->checkedIn()->create(['room_type_id' => $private->id, 'rate_plan_id' => $withDinner->id, 'arrival_date' => '2026-10-08', 'departure_date' => '2026-10-11', 'adults' => 2]);
    $units->checkedIn()->create(['room_type_id' => $dorm->id, 'rate_plan_id' => $roomOnly->id, 'arrival_date' => '2026-10-08', 'departure_date' => '2026-10-11']);
    $units->create(['room_type_id' => $private->id, 'rate_plan_id' => $roomOnly->id, 'arrival_date' => '2026-10-08', 'departure_date' => '2026-10-11']);
    $units->noShow()->create(['room_type_id' => $private->id, 'rate_plan_id' => $roomOnly->id, 'arrival_date' => '2026-10-08', 'departure_date' => '2026-10-09']);
    ReservationUnit::factory()->for($reservation)->dayUse('2026-10-08')->checkedOut()->create(['room_type_id' => $private->id, 'rate_plan_id' => $roomOnly->id]);
    ReservationUnit::factory()->withNights()->checkedIn()->create(['arrival_date' => '2026-10-08', 'departure_date' => '2026-10-11']);
    occupancySnapshot($property, '2026-10-08', ['rooms_available' => 8, 'rooms_sold' => 2, 'beds_available' => 4, 'beds_sold' => 1]);
    occupancySnapshot($property, '2026-10-09', ['rooms_available' => 8, 'rooms_sold' => 1, 'beds_available' => 4, 'beds_sold' => 1]);

    $this->actingAs($user)->get(occupancyUrl($property, '?from=2026-10-08&to=2026-10-09'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.data.0', fn ($row) => collect($row)->only(['checkin_rooms', 'checkin_pax', 'checkout_rooms', 'checkout_pax', 'staying_rooms', 'staying_pax', 'pax', 'private_rooms', 'private_pax', 'dorm_beds', 'breakfast_pax', 'no_breakfast_pax', 'lunch_pax', 'dinner_pax'])->all() === [
            'checkin_rooms' => 2, 'checkin_pax' => 3, 'checkout_rooms' => 0, 'checkout_pax' => 0, 'staying_rooms' => 1, 'staying_pax' => 3,
            'pax' => 6, 'private_rooms' => 2, 'private_pax' => 5, 'dorm_beds' => 1, 'breakfast_pax' => 3, 'no_breakfast_pax' => 3,
            'lunch_pax' => 2, 'dinner_pax' => 2,
        ])
        ->where('rows.data.1.checkin_rooms', 0)
        ->where('rows.data.1.checkout_rooms', 1)
        ->where('rows.data.1.checkout_pax', 3)
        ->where('rows.data.1.staying_pax', 3)
        ->where('rows.data.1.breakfast_pax', 0)
        ->where('totals.figures.pax', 9)
        ->where('totals.figures.staying_pax', 6)
        ->where('totals.figures.private_rooms', 3)
        ->where('totals.figures.dorm_beds', 2)
        ->where('totals.figures.no_breakfast_pax', 6)
        ->where('totals.figures.dinner_pax', 4));
});

test('the lunch, dinner, money, day use and event columns are hidden by default', function () {
    [$user, $property] = reportSetup();

    $this->actingAs($user)->get(occupancyUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('layout.columns', fn ($columns) => collect($columns)->where('visible', false)->pluck('key')->all() === [
            'lunch_pax', 'dinner_pax', 'adr', 'revpar', 'revenue', 'day_use_sold', 'day_use_revenue', 'arrivals', 'departures', 'noshows', 'guests',
        ]));
});
