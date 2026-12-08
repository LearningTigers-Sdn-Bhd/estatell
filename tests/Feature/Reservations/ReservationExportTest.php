<?php

require_once __DIR__.'/../Support/ReportSetup.php';

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportSection;
use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\DefaultRoleEnum;
use App\Enums\ReportKey;
use App\Enums\ReservationGrouping;
use App\Models\BookingSource;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Reports\ReservationsReport;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * A reservation of the property with one unit of three nights.
 *
 * @param  array<string, mixed>  $attributes
 */
function exportBooking(Property $property, string $arrival, array $attributes = []): Reservation
{
    $reservation = Reservation::factory()->create(['property_id' => $property->id, ...$attributes]);
    ReservationUnit::factory()->for($reservation)->withNights()->create([
        'arrival_date' => $arrival,
        'departure_date' => date('Y-m-d', strtotime($arrival.' +3 days')),
    ]);

    return $reservation;
}

/**
 * @return list<list<string>>
 */
function exportCsv(string $content): array
{
    return array_map('str_getcsv', array_values(array_filter(explode("\n", ltrim($content, "\xEF\xBB\xBF")))));
}

test('front desk exports the list with its filters and sort, without reports.view', function () {
    [$front, $property] = reportSetup(DefaultRoleEnum::FrontDesk);
    $ota = BookingSource::factory()->ota()->create(['property_id' => $property->id]);
    $early = exportBooking($property, '2026-10-12', ['booking_source_id' => $ota->id]);
    $late = exportBooking($property, '2026-10-14', ['booking_source_id' => $ota->id]);
    exportBooking($property, '2026-10-13');
    exportBooking($property, '2026-12-01', ['booking_source_id' => $ota->id]);

    $response = $this->actingAs($front)->post("/p/{$property->code}/reservations/export/spreadsheet", [
        'format' => 'csv',
        'from' => '2026-10-10',
        'to' => '2026-10-31',
        'filter' => ['source' => (string) $ota->id],
        'sort' => '-arrival',
    ])->assertOk();

    $rows = exportCsv($response->streamedContent());

    expect($rows[0][0])->toBe('Reference')
        ->and(array_column(array_slice($rows, 1), 0))->toBe([$late->reference, $early->reference]);
});

test('an export of ticked rows reads only those reservations', function () {
    [$front, $property] = reportSetup(DefaultRoleEnum::FrontDesk);
    $first = exportBooking($property, '2026-10-12');
    exportBooking($property, '2026-10-13');
    $third = exportBooking($property, '2026-10-14');
    $read = [];
    DB::listen(function (QueryExecuted $query) use (&$read): void {
        if (str_contains($query->sql, 'from "reservations"') && str_contains($query->sql, '"reservations"."id" in')) {
            $read[] = $query->bindings;
        }
    });

    $response = $this->actingAs($front)->post("/p/{$property->code}/reservations/export/spreadsheet", [
        'format' => 'csv',
        'from' => '2026-10-10',
        'to' => '2026-10-31',
        'rowKeys' => [$third->id, (string) $first->id],
    ])->assertOk();

    expect(array_column(array_slice(exportCsv($response->streamedContent()), 1), 0))->toBe([$first->reference, $third->reference])
        ->and($read)->not->toBeEmpty();
});

test('the export has the fields of the open view', function () {
    [$owner, $property] = reportSetup();
    $columns = array_map(fn ($column): array => ['key' => $column->key, 'visible' => in_array($column->key, ['reference', 'meal_plan'], true)], ReportKey::Reservations->columnsFor($property));
    $this->actingAs($owner)->put(route('reservations.views.fields.update', ['property' => $property->code, 'viewKey' => 'in_house']), ['orientation' => 'portrait', 'columns' => $columns])->assertSessionHasNoErrors();

    $header = fn (array $filter): array => exportCsv($this->actingAs($owner)->post("/p/{$property->code}/reservations/export/spreadsheet", ['format' => 'csv', 'from' => '2026-10-10', 'to' => '2026-10-31', 'filter' => $filter])->assertOk()->streamedContent())[0];

    expect($header(['tab' => 'in_house']))->toHaveCount(2)
        ->and(count($header([])))->toBeGreaterThan(2);

    $preview = $this->actingAs($owner)->post(route('reservations.export.preview', $property->code), ['from' => '2026-10-10', 'to' => '2026-10-31', 'filter' => ['tab' => 'in_house'], 'sort' => '-total', 'orientation' => 'landscape', 'columns' => $columns])->assertOk();

    expect($preview->headers->get('Content-Type'))->toContain('application/pdf');
});

test('the pdf opens for reservations.view', function () {
    [$front, $property] = reportSetup(DefaultRoleEnum::FrontDesk);
    exportBooking($property, '2026-10-12');

    $response = $this->actingAs($front)->post("/p/{$property->code}/reservations/export/pdf", ['from' => '2026-10-10', 'to' => '2026-10-31'])->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/pdf');
});

test('export needs reservations.view, is scoped to the property and takes at most 366 days', function () {
    [$housekeeping, $own] = reportSetup(DefaultRoleEnum::Housekeeping);
    [$front, $property] = reportSetup(DefaultRoleEnum::FrontDesk);

    $this->actingAs($housekeeping)->post("/p/{$own->code}/reservations/export/spreadsheet", ['format' => 'csv'])->assertForbidden();
    $this->actingAs($front)->post("/p/{$own->code}/reservations/export/spreadsheet", ['format' => 'csv'])->assertNotFound();
    $this->actingAs($front)->postJson("/p/{$property->code}/reservations/export/spreadsheet", ['format' => 'csv', 'from' => '2026-01-01', 'to' => '2027-01-02'])
        ->assertJsonValidationErrors('to');
    $this->actingAs($front)->postJson("/p/{$property->code}/reservations/export/spreadsheet", ['format' => 'csv', 'from' => '2026-01-01', 'to' => '2027-01-01'])
        ->assertOk();
});

test('the list tells the page whether to link the guest list report', function (DefaultRoleEnum $role, bool $canViewReports) {
    [$user, $property] = reportSetup($role);

    $this->actingAs($user)->get(route('reservations.index', $property->code))->assertInertia(fn (Assert $page) => $page
        ->where('canViewReports', $canViewReports)
        ->has('orientationOptions', 2));
})->with([
    [DefaultRoleEnum::Manager, true],
    [DefaultRoleEnum::FrontDesk, false],
]);

test('a grouped export has a group column in the spreadsheet and a heading per group in the pdf', function () {
    [$front, $property] = reportSetup(DefaultRoleEnum::FrontDesk);
    $walkIn = BookingSource::factory()->create(['property_id' => $property->id, 'name' => 'Walk-in']);
    $agoda = BookingSource::factory()->ota()->create(['property_id' => $property->id, 'name' => 'Agoda']);
    $walker = exportBooking($property, '2026-10-12', ['booking_source_id' => $walkIn->id]);
    $first = exportBooking($property, '2026-10-13', ['booking_source_id' => $agoda->id]);
    $second = exportBooking($property, '2026-10-14', ['booking_source_id' => $agoda->id]);

    $rows = exportCsv($this->actingAs($front)->post("/p/{$property->code}/reservations/export/spreadsheet", [
        'format' => 'csv', 'from' => '2026-10-10', 'to' => '2026-10-31', 'group_by' => 'source',
    ])->assertOk()->streamedContent());

    expect(array_slice($rows[0], 0, 2))->toBe(['Group', 'Reference'])
        ->and(array_map(fn (array $row): array => array_slice($row, 0, 2), array_slice($rows, 1)))->toBe([
            ['Agoda', $first->reference],
            ['Agoda', $second->reference],
            ['Walk-in', $walker->reference],
        ]);

    $filters = new ReportFilters(from: '2026-10-10', to: '2026-10-31', reservationList: new ReservationListFiltersData(groupBy: ReservationGrouping::Source));
    $report = app(ReservationsReport::class);
    $sections = $report->sections($report->rows($property, $filters), $filters);

    expect(array_map(fn (ReportSection $section): array => [$section->title, count($section->rowKeys)], $sections))->toBe([
        ['Agoda · 2 reservations', 2],
        ['Walk-in · 1 reservation', 1],
    ])
        ->and($report->sections([], new ReportFilters(from: '2026-10-10', to: '2026-10-31')))->toBeNull();

    $pdf = $this->actingAs($front)->post("/p/{$property->code}/reservations/export/pdf", ['from' => '2026-10-10', 'to' => '2026-10-31', 'group_by' => 'source'])->assertOk();

    expect($pdf->headers->get('Content-Type'))->toContain('application/pdf');
});
