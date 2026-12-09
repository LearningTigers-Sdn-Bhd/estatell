<?php

require_once __DIR__.'/../Support/ReportSetup.php';

use App\Data\Reports\ReportFilters;
use App\Enums\DefaultRoleEnum;
use App\Enums\ReportKey;
use App\Enums\RoomBlockReason;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionCategory;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\Bed;
use App\Models\ChargeItem;
use App\Models\DailyStatistic;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\ReportLayout;
use App\Models\ReportLayoutColumn;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\UnitAddOn;
use App\Services\Reports\HistoryForecastReport;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReportPdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\SimpleExcel\SimpleExcelReader;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

function historyForecastUrl(Property $property, string $query = ''): string
{
    return "/p/{$property->code}/reports/history-forecast".$query;
}

/**
 * A room type with five rooms, a room revenue code with 10% tax, and the rate plan the units use.
 *
 * @return array{roomType: RoomType, roomCode: TransactionCode, plan: RatePlan, folio: Folio}
 */
function historyForecastSetup(Property $property): array
{
    $roomType = RoomType::factory()->for($property)->create();
    Room::factory()->count(5)->for($property)->create(['room_type_id' => $roomType->id]);
    $roomCode = TransactionCode::factory()->for($property)->system(SystemTransactionCode::RoomRevenue)->create();
    Tax::factory()->for($property)->create(['rate' => '10.00'])->applicableTransactionCodes()->attach($roomCode);
    $plan = RatePlan::factory()->for($property)->create();

    return ['roomType' => $roomType, 'roomCode' => $roomCode, 'plan' => $plan, 'folio' => Folio::factory()->create(['property_id' => $property->id])];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function historyForecastUnit(Property $property, array $setup, string $arrival, string $departure, array $attributes = [], ?string $state = null): ReservationUnit
{
    return ReservationUnit::factory()
        ->when($state !== null, fn ($factory) => $factory->{$state}())
        ->for(Reservation::factory()->create(['property_id' => $property->id]))
        ->withNights()
        ->create(['room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id, 'arrival_date' => $arrival, 'departure_date' => $departure, ...$attributes]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function historyForecastLine(Folio $folio, TransactionCode $code, string $amount, string $date, array $attributes = []): FolioLine
{
    return FolioLine::factory()->create(['folio_id' => $folio->id, 'transaction_code_id' => $code->id, 'kind' => $code->kind, 'amount' => $amount, 'unit_amount' => ltrim($amount, '-'), 'posting_date' => $date, ...$attributes]);
}

/**
 * @return array<string, array<string, mixed>>
 */
function historyForecastRows(Property $property, string $from, string $to): array
{
    return collect(app(HistoryForecastReport::class)->rows($property, new ReportFilters($from, $to)))
        ->mapWithKeys(fn ($row): array => [$row->key => [...$row->toArray(), 'basis' => $row->basis->value]])
        ->all();
}

test('the page needs reports.view, is scoped to the property and opens on the business month', function () {
    [$front, $frontProperty] = reportSetup(DefaultRoleEnum::FrontDesk);
    [$manager, $own] = reportSetup();
    [, $other] = reportSetup();

    $this->actingAs($front)->get(historyForecastUrl($frontProperty))->assertForbidden();
    $this->actingAs($manager)->get(historyForecastUrl($other))->assertNotFound();
    $this->actingAs($manager)->get(historyForecastUrl($own))->assertInertia(fn (Assert $page) => $page
        ->component('reports/history-forecast')
        ->where('from', '2026-10-01')
        ->where('to', '2026-10-31')
        ->where('sort', 'date')
        ->has('layout.columns', 21)
        ->where('layout.columns', fn ($columns) => collect($columns)->where('visible', false)->pluck('key')->all() === ['extra_charges', 'receipts'])
        ->where('sections.0.title', 'Today and forecast')
        ->where('layout.orientation', 'landscape')
        ->has('rows.data', 22));
});

test('a closed date reads the audit snapshot and the ledger, with complimentary nights out of ADR', function () {
    [, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => '2026-10-08', 'rooms_available' => 10, 'rooms_sold' => 4, 'beds_available' => 0, 'beds_sold' => 0, 'in_house_guests' => 7]);
    historyForecastUnit($property, $setup, '2026-10-08', '2026-10-09', ['rate_plan_id' => RatePlan::factory()->for($property)->complimentary()->create()->id], 'checkedOut');
    $food = TransactionCode::factory()->for($property)->create(['kind' => TransactionKind::Charge, 'category' => TransactionCategory::FoodAndBeverage]);
    historyForecastLine($setup['folio'], $setup['roomCode'], '300.00', '2026-10-08');
    historyForecastLine($setup['folio'], $food, '50.00', '2026-10-08');
    historyForecastLine($setup['folio'], Tax::query()->sole()->transactionCode, '28.00', '2026-10-08');
    historyForecastLine($setup['folio'], TransactionCode::factory()->for($property)->system(SystemTransactionCode::CashPayment)->create(), '-200.00', '2026-10-08');
    historyForecastLine($setup['folio'], TransactionCode::factory()->for($property)->system(SystemTransactionCode::DirectBillPayment)->create(), '-100.00', '2026-10-08');

    expect(historyForecastRows($property, '2026-10-08', '2026-10-08')['2026-10-08'])->toMatchArray([
        'basis' => 'actual',
        'available' => 10,
        'sold' => 4,
        'complimentary' => 1,
        'occupancy' => '40.00',
        'adr' => '100.00',
        'revpar' => '30.00',
        'pax' => 7,
        'room_charges' => '300.00',
        'extra_charges' => '50.00',
        'tax' => '28.00',
        'receipts' => '200.00',
    ]);
});

test('a later date forecasts from the books at today\'s prices and taxes, with no receipts', function () {
    [, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    historyForecastUnit($property, $setup, '2026-10-11', '2026-10-13', ['adults' => 2, 'children' => 1]);
    $comp = historyForecastUnit($property, $setup, '2026-10-11', '2026-10-12', ['adults' => 2, 'children' => 0, 'rate_plan_id' => RatePlan::factory()->for($property)->complimentary()->create()->id]);
    $comp->nights()->update(['base_amount' => '0.00', 'amount' => '0.00']);
    historyForecastUnit($property, $setup, '2026-10-11', '2026-10-12', ['status' => UnitStatus::Cancelled]);

    expect(historyForecastRows($property, '2026-10-11', '2026-10-11')['2026-10-11'])->toMatchArray([
        'basis' => 'forecast',
        'available' => 5,
        'sold' => 2,
        'complimentary' => 1,
        'occupancy' => '40.00',
        'adr' => '100.00',
        'revpar' => '20.00',
        'pax' => 5,
        'room_charges' => '100.00',
        'extra_charges' => '0.00',
        'tax' => '10.00',
        'receipts' => null,
    ]);
});

test('today adds what is posted to what is still to post, and never counts a posted night twice', function () {
    [, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    $posted = historyForecastUnit($property, $setup, '2026-10-10', '2026-10-11', state: 'checkedIn');
    historyForecastUnit($property, $setup, '2026-10-10', '2026-10-11');
    historyForecastLine($setup['folio'], $setup['roomCode'], '100.00', '2026-10-10', ['idempotency_key' => 'night:'.$posted->nights()->sole()->id]);
    historyForecastLine($setup['folio'], TransactionCode::factory()->for($property)->create(['kind' => TransactionKind::Charge, 'category' => TransactionCategory::FoodAndBeverage]), '20.00', '2026-10-10');
    historyForecastLine($setup['folio'], TransactionCode::factory()->for($property)->system(SystemTransactionCode::CashPayment)->create(), '-50.00', '2026-10-10');

    expect(historyForecastRows($property, '2026-10-10', '2026-10-10')['2026-10-10'])->toMatchArray([
        'basis' => 'today',
        'sold' => 2,
        'room_charges' => '200.00',
        'extra_charges' => '20.00',
        'tax' => '10.00',
        'receipts' => '50.00',
    ]);
});

test('the total row sums the figures and works the rates out again', function () {
    [, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    historyForecastUnit($property, $setup, '2026-10-11', '2026-10-13');

    $totals = ReportKey::HistoryForecast->totals(app(HistoryForecastReport::class)->rows($property, new ReportFilters('2026-10-11', '2026-10-12')));

    expect($totals->figures)->toMatchArray([
        'available' => 10,
        'sold' => 2,
        'occupancy' => '20.00',
        'adr' => '100.00',
        'room_charges' => '200.00',
        'tax' => '20.00',
        'receipts' => '0.00',
    ]);
});

test('the rows cost the same number of queries however many bookings the dates hold', function () {
    [, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    $count = function () use ($property): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(HistoryForecastReport::class)->rows($property, new ReportFilters('2026-10-08', '2026-10-20'));
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    historyForecastUnit($property, $setup, '2026-10-11', '2026-10-14');
    Model::preventLazyLoading();

    try {
        $count();
        $few = $count();

        foreach (range(1, 3) as $ignored) {
            historyForecastUnit($property, $setup, '2026-10-12', '2026-10-15');
        }

        $many = $count();
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($many)->toBe($few);
});

test('the chart marks the forecast days, and a month that holds today is Today', function () {
    [$user, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    historyForecastUnit($property, $setup, '2026-10-11', '2026-10-13');

    $this->actingAs($user)->get(historyForecastUrl($property, '?from=2026-10-10&to=2026-10-12'))->assertInertia(fn (Assert $page) => $page
        ->where('chart.step', 'day')
        ->where('chart.points', fn ($points) => collect($points)->map(fn ($point) => [$point['date'], $point['basis'], $point['occupancy'], $point['revenue']])->all() === [
            ['2026-10-10', 'today', '0.00', '0.00'],
            ['2026-10-11', 'forecast', '20.00', '100.00'],
            ['2026-10-12', 'forecast', '20.00', '100.00'],
        ]));

    $this->actingAs($user)->get(historyForecastUrl($property, '?from=2026-10-10&to=2026-12-31'))->assertInertia(fn (Assert $page) => $page
        ->where('chart.step', 'month')
        ->where('chart.points', fn ($points) => collect($points)->map(fn ($point) => [$point['date'], $point['basis']])->all() === [
            ['2026-10', 'today'],
            ['2026-11', 'forecast'],
            ['2026-12', 'forecast'],
        ])
        ->where('chart.points.0.revenue', '200.00'));
});

test('a closed date splits the extra charges into food and beverage, net of its discounts, and other, with the front desk counts of the audit', function () {
    [, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => '2026-10-08', 'arrivals' => 3, 'departures' => 2, 'no_shows' => 1, 'day_use_sold' => 4]);
    $food = TransactionCode::factory()->for($property)->create(['kind' => TransactionKind::Charge, 'category' => TransactionCategory::FoodAndBeverage]);
    $laundry = TransactionCode::factory()->for($property)->create(['kind' => TransactionKind::Charge, 'category' => TransactionCategory::Laundry]);
    $discount = TransactionCode::factory()->for($property)->create(['kind' => TransactionKind::Adjustment, 'category' => TransactionCategory::Discount]);
    $meal = historyForecastLine($setup['folio'], $food, '50.00', '2026-10-08');
    historyForecastLine($setup['folio'], $discount, '-10.00', '2026-10-08', ['parent_line_id' => $meal->id]);
    historyForecastLine($setup['folio'], $laundry, '15.00', '2026-10-08');

    expect(historyForecastRows($property, '2026-10-08', '2026-10-08')['2026-10-08'])->toMatchArray([
        'food_revenue' => '40.00',
        'other_revenue' => '15.00',
        'extra_charges' => '55.00',
        'arrivals' => 3,
        'departures' => 2,
        'no_shows' => 1,
        'day_use' => 4,
    ]);
});

test('a later date counts the booked arrivals, departures and day use, and the food still to post', function () {
    [, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    $unit = historyForecastUnit($property, $setup, '2026-10-11', '2026-10-12');
    historyForecastUnit($property, $setup, '2026-10-10', '2026-10-11');
    historyForecastUnit($property, $setup, '2026-10-11', '2026-10-12', ['status' => UnitStatus::Cancelled]);
    ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $property->id]))->dayUse('2026-10-11')->create(['room_type_id' => $setup['roomType']->id, 'rate_plan_id' => $setup['plan']->id]);
    $food = TransactionCode::factory()->for($property)->create(['kind' => TransactionKind::Charge, 'category' => TransactionCategory::FoodAndBeverage]);
    $item = ChargeItem::factory()->create(['property_id' => $property->id, 'transaction_code_id' => $food->id]);
    UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id, 'charge_item_id' => $item->id, 'unit_amount' => '25.00', 'quantity' => 2]);

    expect(historyForecastRows($property, '2026-10-11', '2026-10-11')['2026-10-11'])->toMatchArray([
        'arrivals' => 2,
        'departures' => 2,
        'day_use' => 1,
        'no_shows' => null,
        'food_revenue' => '50.00',
        'other_revenue' => '0.00',
        'extra_charges' => '50.00',
    ]);
});

test('an owner use block is house use and any other block is out of order, and with available they make every unit', function () {
    [, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    $rooms = Room::query()->where('room_type_id', $setup['roomType']->id)->get();
    $dorm = Room::factory()->for($property)->create(['room_type_id' => RoomType::factory()->for($property)->bed()->create()->id]);
    Bed::factory()->count(4)->create(['room_id' => $dorm->id]);
    $dates = ['starts_on' => '2026-10-11', 'ends_on' => '2026-10-11'];
    RoomBlock::factory()->create(['room_id' => $rooms[0]->id, 'reason' => RoomBlockReason::OwnerUse, ...$dates]);
    RoomBlock::factory()->create(['room_id' => $rooms[1]->id, 'reason' => RoomBlockReason::Maintenance, ...$dates]);
    RoomBlock::factory()->create(['room_id' => $dorm->id, 'reason' => RoomBlockReason::OutOfOrder, ...$dates]);
    RoomBlock::factory()->completed()->create(['room_id' => $rooms[2]->id, 'reason' => RoomBlockReason::OwnerUse, ...$dates]);
    RoomBlock::factory()->create(['reason' => RoomBlockReason::OwnerUse, ...$dates]);

    $rows = historyForecastRows($property, '2026-10-11', '2026-10-12');

    expect($rows['2026-10-11'])->toMatchArray(['available' => 3, 'house_use' => 1, 'out_of_order' => 5])
        ->and($rows['2026-10-12'])->toMatchArray(['available' => 9, 'house_use' => 0, 'out_of_order' => 0]);
});

test('a closed date counts a block that ended early up to the night before it ended', function () {
    [, $property] = reportSetup();
    $setup = historyForecastSetup($property);

    foreach (['2026-10-07', '2026-10-08', '2026-10-09'] as $date) {
        DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => $date]);
    }

    RoomBlock::factory()->create([
        'room_id' => Room::query()->where('room_type_id', $setup['roomType']->id)->value('id'),
        'reason' => RoomBlockReason::OwnerUse,
        'starts_on' => '2026-10-07',
        'ends_on' => '2026-10-12',
    ])->forceFill(['completed_at' => '2026-10-09 04:00:00'])->save();

    expect(array_column(historyForecastRows($property, '2026-10-07', '2026-10-10'), 'house_use', 'key'))
        ->toBe(['2026-10-07' => 1, '2026-10-08' => 1, '2026-10-09' => 0, '2026-10-10' => 0]);
});

test('closed dates and today with the forecast are two sections, each with its total under the columns', function () {
    [$user, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => '2026-10-09', 'rooms_available' => 5, 'rooms_sold' => 4, 'beds_available' => 0, 'beds_sold' => 0, 'no_shows' => 2]);
    historyForecastUnit($property, $setup, '2026-10-10', '2026-10-12');

    $this->actingAs($user)->get(historyForecastUrl($property, '?from=2026-10-09&to=2026-10-11&sort=-sold'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.data', fn ($rows) => collect($rows)->pluck('key')->all() === ['2026-10-09', '2026-10-10', '2026-10-11'])
        ->has('sections', 2)
        ->where('sections.0.title', 'Actual')
        ->where('sections.0.rowKeys', ['2026-10-09'])
        ->where('sections.0.totals.figures.occupancy', '80.00')
        ->where('sections.1.title', 'Today and forecast')
        ->where('sections.1.rowKeys', ['2026-10-10', '2026-10-11'])
        ->where('sections.1.totals.figures.sold', 2)
        ->where('sections.1.totals.figures.occupancy', '20.00')
        ->where('totals.label', 'Grand total')
        ->where('totals.figures.sold', 6)
        ->where('totals.figures.no_shows', 2)
        ->where('totals.figures.occupancy', '40.00'));
});

test('a range with one section has only the report total', function () {
    [, $property] = reportSetup();
    historyForecastSetup($property);
    $filters = new ReportFilters('2026-10-11', '2026-10-12');
    $rows = app(HistoryForecastReport::class)->rows($property, $filters);

    expect(ReportKey::HistoryForecast->sections($rows, $filters))->toHaveCount(1)
        ->and(ReportKey::HistoryForecast->sections($rows, $filters)[0]->totals)->toBeNull()
        ->and(ReportKey::HistoryForecast->totals($rows)->label)->toBeNull()
        ->and(ReportKey::HistoryForecast->totals($rows)->figures['no_shows'])->toBeNull();
});

test('the spreadsheet has each section with its total, an empty row between them and the grand total last', function () {
    [$user, $property] = reportSetup();
    historyForecastSetup($property);
    DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => '2026-10-09', 'rooms_available' => 5, 'beds_available' => 0]);

    $response = $this->actingAs($user)->post("/p/{$property->code}/reports/history-forecast/spreadsheet", ['from' => '2026-10-09', 'to' => '2026-10-11', 'format' => 'xlsx'])->assertOk();
    $copy = tempnam(sys_get_temp_dir(), 'report').'.xlsx';
    copy($response->baseResponse->getFile()->getPathname(), $copy);
    $rows = SimpleExcelReader::create($copy)->preserveEmptyRows()->getRows()->map(fn (array $row): array => [$row['Date'] ?? '', $row['Available'] ?? ''])->all();
    unlink($copy);

    expect($rows)->toEqual([
        ['2026-10-09', 5],
        ['Total', 5],
        ['', ''],
        ['2026-10-10', 5],
        ['2026-10-11', 5],
        ['Total', 10],
        ['Grand total', 15],
    ]);
});

test('the PDF prints both sections in one table, with their totals', function () {
    [, $property] = reportSetup();
    historyForecastSetup($property);
    DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => '2026-10-09']);
    $layout = app(ReportLayoutResolver::class)->resolve($property, ReportKey::HistoryForecast);

    $html = app(ReportPdf::class)->make($property, ReportKey::HistoryForecast, new ReportFilters('2026-10-09', '2026-10-11'), $layout)->getDomPDF()->outputHtml();

    expect(substr_count($html, '<thead>'))->toBe(1)
        ->and(substr_count($html, '<strong>Total</strong>'))->toBe(2)
        ->and($html)->toContain('<strong>Actual</strong>', '<strong>Today and forecast</strong>', '<strong>Grand total</strong>')
        ->not->toContain('page-break-before: always');
});

test('a layout saved before the new columns keeps what it shows', function () {
    [, $property] = reportSetup();
    $layout = ReportLayout::factory()->create(['property_id' => $property->id, 'report_key' => ReportKey::HistoryForecast]);

    foreach (['date', 'basis', 'available', 'sold', 'complimentary', 'occupancy', 'adr', 'revpar', 'pax', 'room_charges', 'extra_charges', 'tax', 'receipts'] as $position => $key) {
        ReportLayoutColumn::factory()->create(['report_layout_id' => $layout->id, 'column_key' => $key, 'position' => $position, 'is_visible' => $key !== 'pax']);
    }

    expect(app(ReportLayoutResolver::class)->resolve($property, ReportKey::HistoryForecast)->visibleKeys())
        ->toBe(['date', 'basis', 'available', 'sold', 'complimentary', 'occupancy', 'adr', 'revpar', 'room_charges', 'extra_charges', 'tax', 'receipts']);
});

test('private rooms and dorm beds have their own occupancy beside the combined one, on closed and later dates and in the totals', function () {
    [$user, $property] = reportSetup();
    $setup = historyForecastSetup($property);
    $dormType = RoomType::factory()->for($property)->bed()->create();
    Bed::factory()->count(4)->create(['room_id' => Room::factory()->for($property)->create(['room_type_id' => $dormType->id])->id]);
    DailyStatistic::factory()->create(['property_id' => $property->id, 'business_date' => '2026-10-09', 'rooms_available' => 5, 'rooms_sold' => 4, 'beds_available' => 0, 'beds_sold' => 0]);
    historyForecastUnit($property, $setup, '2026-10-11', '2026-10-12');
    historyForecastUnit($property, $setup, '2026-10-11', '2026-10-12', ['room_type_id' => $dormType->id]);
    historyForecastUnit($property, $setup, '2026-10-11', '2026-10-12', ['room_type_id' => $dormType->id]);

    $rows = historyForecastRows($property, '2026-10-09', '2026-10-11');

    expect($rows['2026-10-09'])->toMatchArray(['private_occupancy' => '80.00', 'dorm_occupancy' => null, 'occupancy' => '80.00'])
        ->and($rows['2026-10-11'])->toMatchArray(['available' => 9, 'sold' => 3, 'private_occupancy' => '20.00', 'dorm_occupancy' => '50.00', 'occupancy' => '33.33']);

    $this->actingAs($user)->get(historyForecastUrl($property, '?from=2026-10-09&to=2026-10-11'))->assertInertia(fn (Assert $page) => $page
        ->has('layout.columns', 23)
        ->where('sections.0.totals.figures.dorm_occupancy', null)
        ->where('sections.1.totals.figures.private_occupancy', '10.00')
        ->where('sections.1.totals.figures.dorm_occupancy', '25.00')
        ->where('totals.figures.private_occupancy', '33.33')
        ->where('totals.figures.dorm_occupancy', '25.00'));
});
