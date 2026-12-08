<?php

require_once __DIR__.'/../Support/ReportSetup.php';

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReservationRow;
use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\RemarkKind;
use App\Enums\ReportKey;
use App\Models\BookingSource;
use App\Models\Company;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Models\ReservationView;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reservations\ReservationDirectory;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * A reservation of the property with one unit of three priced nights.
 *
 * @param  array<string, mixed>  $attributes
 */
function reservationsReportBooking(Property $property, string $arrival = '2026-10-12', array $attributes = []): Reservation
{
    $reservation = Reservation::factory()->create(['property_id' => $property->id, ...$attributes]);
    ReservationUnit::factory()->for($reservation)->withNights()->create([
        'arrival_date' => $arrival,
        'departure_date' => date('Y-m-d', strtotime($arrival.' +3 days')),
    ]);

    return $reservation;
}

/**
 * @return list<ReservationRow>
 */
function reservationsReportRows(Property $property, ?ReservationListFiltersData $list = null, string $from = '2026-10-10', string $to = '2026-10-31', ?array $rowKeys = null): array
{
    return ReportKey::Reservations->report()->rows($property, new ReportFilters($from, $to, reservationList: $list), $rowKeys);
}

test('the rows are the list page\'s reservations in the list\'s order for the same filters', function () {
    [$user, $property] = reportSetup();
    $ota = BookingSource::factory()->ota()->create(['property_id' => $property->id]);
    $first = reservationsReportBooking($property, '2026-10-12', ['booking_source_id' => $ota->id]);
    $second = reservationsReportBooking($property, '2026-10-14', ['booking_source_id' => $ota->id]);
    reservationsReportBooking($property, '2026-10-13');
    reservationsReportBooking($property, '2026-11-20', ['booking_source_id' => $ota->id]);
    reservationsReportBooking(Property::factory()->create());
    $query = ['filter' => ['source' => (string) $ota->id, 'stay' => '2026-10-10_2026-10-31'], 'sort' => '-arrival'];

    $listed = [];
    $this->actingAs($user)->get(route('reservations.index', ['property' => $property->code, ...$query]))
        ->assertInertia(function (Assert $page) use (&$listed): void {
            $listed = collect($page->toArray()['props']['reservations']['data'])->pluck('reference')->all();
        });
    $filters = app(ReservationDirectory::class)->filters($property, Request::create('/', 'GET', $query));

    expect($listed)->toBe([$second->reference, $first->reference])
        ->and(array_map(fn (ReservationRow $row): string => $row->reference, reservationsReportRows($property, $filters)))->toBe($listed);
});

test('the rows follow the open saved view, its source among them', function () {
    [, $property] = reportSetup();
    $phone = BookingSource::factory()->create(['property_id' => $property->id]);
    $kept = reservationsReportBooking($property, '2026-10-12', ['booking_source_id' => $phone->id]);
    reservationsReportBooking($property, '2026-10-13');
    $view = ReservationView::factory()->for($property)->create(['booking_source_id' => $phone->id]);
    $filters = app(ReservationDirectory::class)->filters($property, Request::create('/', 'GET', ['filter' => ['tab' => (string) $view->id]]));

    expect(array_map(fn (ReservationRow $row): int => $row->key, reservationsReportRows($property, $filters)))->toBe([$kept->id]);
});

test('the report date range is the stay filter', function () {
    [, $property] = reportSetup();
    $inRange = reservationsReportBooking($property, '2026-10-12');
    reservationsReportBooking($property, '2026-11-20');
    $openEnded = new ReservationListFiltersData(stayMode: 'default', stayFrom: '2026-10-10');

    expect(array_map(fn (ReservationRow $row): int => $row->key, reservationsReportRows($property, $openEnded)))->toBe([$inRange->id]);
});

test('row keys keep only those reservations of the filters', function () {
    [, $property] = reportSetup();
    $kept = reservationsReportBooking($property, '2026-10-12');
    reservationsReportBooking($property, '2026-10-13');
    $other = reservationsReportBooking(Property::factory()->create());

    expect(array_map(fn (ReservationRow $row): int => $row->key, reservationsReportRows($property, rowKeys: [$kept->id, (string) $other->id])))->toBe([$kept->id]);
});

test('a row has the list money and the hidden fields', function () {
    [, $property] = reportSetup();
    $company = Company::factory()->create(['property_id' => $property->id, 'name' => 'Tan Travel']);
    $reservation = reservationsReportBooking($property, '2026-10-12', ['company_id' => $company->id]);
    ReservationRemark::factory()->for($reservation)->create(['kind' => RemarkKind::Dietary, 'body' => 'No nuts']);
    ReservationRemark::factory()->for($reservation)->create(['kind' => RemarkKind::Payment, 'body' => 'Pays at check-in']);

    $row = reservationsReportRows($property)[0];
    $money = app(ReservationDirectory::class)->money($reservation);

    expect([$row->total, $row->paid, $row->billed, $row->balance])->toBe([$money['total'], $money['paid'], $money['billed'], $money['balance']])
        ->and($row->company)->toBe('Tan Travel')
        ->and($row->dietary_remarks)->toBe('No nuts')
        ->and($row->payment_remarks)->toBe('Pays at check-in')
        ->and($row->housekeeping_remarks)->toBeNull()
        ->and($row->cells()['stay'])->toBe('12 Oct 2026 – 15 Oct 2026 (3 nights)');
});

test('the layout shows the list fields and hides the others until turned on', function () {
    [, $property] = reportSetup();

    expect(app(ReportLayoutResolver::class)->resolve($property, ReportKey::Reservations)->visibleKeys())
        ->toBe(['reference', 'booker', 'stay', 'units', 'rooms', 'source', 'status', 'total', 'paid', 'balance', 'dietary_remarks']);
});

test('the report is not in the reports menu and has the shared export routes', function () {
    expect(ReportKey::Reservations->listedInReportsMenu())->toBeFalse()
        ->and(ReportKey::exportableValues())->toContain('reservations');
});
