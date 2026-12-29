<?php

use App\Enums\TransportChargeType;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\TransportRoute;
use App\Models\UnitTransportLeg;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/ReportSetup.php';

use App\Data\Reports\ArrivalRow;
use App\Data\Reports\ReportFilters;
use App\Enums\DefaultRoleEnum;
use App\Enums\PermissionEnum;
use App\Enums\RemarkKind;
use App\Enums\ReportKey;
use App\Enums\StayType;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\Company;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Guest;
use App\Models\MarketSegment;
use App\Models\MealPeriod;
use App\Models\Property;
use App\Models\RatePlanInclusion;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\UnitDayUse;
use App\Models\UnitGuest;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Reports\ArrivalsReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * @param  array<string, mixed>  $attributes  Unit attributes.
 */
function arrivingUnit(Property $property, string $arrival = '2026-10-10', array $attributes = [], array $reservation = []): ReservationUnit
{
    $booking = Reservation::factory()->create(['property_id' => $property->id, ...$reservation]);

    return ReservationUnit::factory()->for($booking)->create([
        'arrival_date' => $arrival,
        'departure_date' => date('Y-m-d', strtotime($arrival.' +2 days')),
        ...$attributes,
    ]);
}

function arrivalsUrl(Property $property, string $query = ''): string
{
    return "/p/{$property->code}/reports/guest-list?tab=arrivals".($query === '' ? '' : '&'.ltrim($query, '?'));
}

test('a user without reports.view gets 403 and another property returns 404', function () {
    [$front, $property] = reportSetup(DefaultRoleEnum::FrontDesk);

    $this->actingAs($front)->get(arrivalsUrl($property))->assertForbidden();

    [$manager, $own] = reportSetup();
    [, $other] = reportSetup();

    $this->actingAs($manager)->get(arrivalsUrl($own))->assertOk();
    $this->actingAs($manager)->get(arrivalsUrl($other))->assertNotFound();
});

test('the page opens on the business date and lists the units that arrive', function () {
    [$user, $property] = reportSetup();
    arrivingUnit($property, '2026-10-10');
    arrivingUnit($property, '2026-10-11');

    $this->actingAs($user)->get(arrivalsUrl($property))->assertInertia(fn (Assert $page) => $page
        ->component('reports/guest-list')
        ->where('from', '2026-10-10')
        ->where('to', '2026-10-10')
        ->where('businessDate.date', '2026-10-10')
        ->has('businessDate.timeZone')
        ->where('maxRangeDays', 31)
        ->where('sort', 'arrival')
        ->has('layout.columns', 31)
        ->where('layout.orientation', 'portrait')
        ->where('canEditLayout', true)
        ->has('rows.data', 1)
        ->where('rows.meta.total', 1));
});

test('a day use unit shows its hours in place of the nights', function () {
    [, $property] = reportSetup();
    $unit = arrivingUnit($property, '2026-10-10', ['stay_type' => StayType::DayUse, 'departure_date' => '2026-10-10', 'arrival_time' => '10:00', 'departure_time' => '14:00']);
    UnitDayUse::factory()->create(['reservation_unit_id' => $unit->id, 'date' => '2026-10-10', 'starts_at' => '10:00', 'ends_at' => '14:00']);
    $overnight = arrivingUnit($property, '2026-10-10');
    $rows = collect(app(ArrivalsReport::class)->rows($property, new ReportFilters('2026-10-10', '2026-10-10')))->keyBy('key');

    expect($rows[$unit->id]->cells()['nights'])->toBe('Day use · 10:00–14:00')
        ->and($rows[$unit->id]->values()['nights'])->toBe('Day use · 10:00–14:00')
        ->and($rows[$overnight->id]->cells()['nights'])->toBe('2');
});

test('a single date in the URL is used for both ends', function () {
    [$user, $property] = reportSetup();
    arrivingUnit($property, '2026-10-12');

    $this->actingAs($user)->get(arrivalsUrl($property, '?from=2026-10-12'))->assertInertia(fn (Assert $page) => $page
        ->where('to', '2026-10-12')
        ->has('rows.data', 1));
});

test('each row shows the guest, room, company, total, paid and balance of the unit', function () {
    [$user, $property] = reportSetup();
    $company = Company::factory()->for($property)->create(['name' => 'Borneo Travel']);
    $unit = arrivingUnit($property, '2026-10-10', ['adults' => 2, 'children' => 1], ['company_id' => $company->id]);
    $guest = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Tan Wei Ming', 'phone' => '+60123456789']);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $guest->id]);
    $room = Room::factory()->for($property)->create(['room_type_id' => $unit->room_type_id, 'number' => '204']);
    UnitNight::factory()->create(['reservation_unit_id' => $unit->id, 'date' => '2026-10-10', 'room_id' => $room->id]);
    $folio = Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $unit->reservation_id]);
    FolioLine::factory()->create(['folio_id' => $folio->id, 'amount' => '350.00', 'unit_amount' => '350.00']);
    FolioLine::factory()->payment('80.00')->create(['folio_id' => $folio->id]);
    FolioLine::factory()->create(['folio_id' => $folio->id, 'kind' => TransactionKind::Payment, 'description' => 'Refund', 'amount' => '30.00', 'unit_amount' => '30.00']);
    $voided = Folio::factory()->voided()->create(['property_id' => $property->id, 'reservation_id' => $unit->reservation_id]);
    FolioLine::factory()->create(['folio_id' => $voided->id, 'amount' => '999.00', 'unit_amount' => '999.00']);

    $this->actingAs($user)->get(arrivalsUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('rows.data.0.key', $unit->id)
        ->where('rows.data.0.reservation', $unit->reservation->reference)
        ->where('rows.data.0.guest', 'Tan Wei Ming')
        ->where('rows.data.0.phone', '+60123456789')
        ->where('rows.data.0.arrival', '2026-10-10')
        ->where('rows.data.0.nights', 2)
        ->where('rows.data.0.unit', "{$unit->roomType->name} / 204")
        ->where('rows.data.0.guests', '2 / 1')
        ->where('rows.data.0.company', 'Borneo Travel')
        ->where('rows.data.0.status.value', 'confirmed')
        ->where('rows.data.0.total', '350.00')
        ->where('rows.data.0.paid', '50.00')
        ->where('rows.data.0.balance', '300.00'));
});

test('the total row sums nights, adults and children and counts each reservation total, paid and balance once', function () {
    [$user, $property] = reportSetup();
    $group = arrivingUnit($property, '2026-10-10', ['adults' => 2, 'children' => 1]);
    $second = ReservationUnit::factory()->for($group->reservation)->create(['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12', 'adults' => 2, 'children' => 0]);
    $single = arrivingUnit($property, '2026-10-10', ['adults' => 1, 'children' => 0]);
    $groupFolio = Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $group->reservation_id]);
    FolioLine::factory()->create(['folio_id' => $groupFolio->id, 'amount' => '1200.00', 'unit_amount' => '1200.00']);
    $singleFolio = Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $single->reservation_id]);
    FolioLine::factory()->create(['folio_id' => $singleFolio->id, 'amount' => '150.00', 'unit_amount' => '150.00']);
    FolioLine::factory()->payment('400.00')->create(['folio_id' => $groupFolio->id]);

    $this->actingAs($user)->get(arrivalsUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('totals.figures.nights', 6)
        ->where('totals.figures.adults', 5)
        ->where('totals.figures.children', 1)
        ->where('totals.figures.total', '1350.00')
        ->where('totals.figures.paid', '400.00')
        ->where('totals.figures.balance', '950.00')
        ->where('totals.figures.guest', null));

    $selected = app(ArrivalsReport::class)->rows($property, new ReportFilters('2026-10-10', '2026-10-10'), [$second->id, $single->id]);

    expect(ReportKey::Arrivals->totals($selected)->figures)->toMatchArray(['nights' => 4, 'adults' => 3, 'children' => 0, 'total' => '1350.00', 'paid' => '400.00', 'balance' => '950.00']);
});

test('only the units of this property appear', function () {
    [$user, $property] = reportSetup();
    [, $other] = reportSetup();
    $own = arrivingUnit($property);
    arrivingUnit($other);

    $this->actingAs($user)->get(arrivalsUrl($property))->assertInertia(fn (Assert $page) => $page
        ->has('rows.data', 1)
        ->where('rows.data.0.key', $own->id));
});

test('cancelled and no-show units are left out and checked in units stay', function () {
    [$user, $property] = reportSetup();
    arrivingUnit($property, '2026-10-10', ['status' => UnitStatus::Cancelled]);
    arrivingUnit($property, '2026-10-10', ['status' => UnitStatus::NoShow]);
    arrivingUnit($property, '2026-10-10', ['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]);
    arrivingUnit($property, '2026-10-10', ['status' => UnitStatus::CheckedOut, 'checked_in_at' => now()->subDay(), 'checked_out_at' => now()]);
    arrivingUnit($property, '2026-10-10');

    $this->actingAs($user)->get(arrivalsUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('rows.meta.total', 3));
});

test('a range with the end before the start is rejected', function () {
    [$user, $property] = reportSetup();

    $this->actingAs($user)->get(arrivalsUrl($property, '?from=2026-10-12&to=2026-10-10'))
        ->assertSessionHasErrors('to');
});

test('a range longer than 31 days is rejected and 31 days is allowed', function () {
    [$user, $property] = reportSetup();

    $this->actingAs($user)->get(arrivalsUrl($property, '?from=2026-10-01&to=2026-11-01'))
        ->assertSessionHasErrors('to');
    $this->actingAs($user)->get(arrivalsUrl($property, '?from=2026-10-01&to=2026-10-31'))
        ->assertSessionDoesntHaveErrors();
});

test('a date in the wrong format is rejected', function () {
    [$user, $property] = reportSetup();

    $this->actingAs($user)->get(arrivalsUrl($property, '?from=10-10-2026'))
        ->assertSessionHasErrors('from');
});

test('the report returns only the requested row keys', function () {
    [, $property] = reportSetup();
    $first = arrivingUnit($property);
    $second = arrivingUnit($property);
    arrivingUnit($property);
    $filters = new ReportFilters('2026-10-10', '2026-10-10');
    $report = app(ArrivalsReport::class);

    expect($report->rows($property, $filters))->toHaveCount(3)
        ->and(array_map(fn (ArrivalRow $row): int => $row->key, $report->rows($property, $filters, [$first->id, $second->id])))->toBe([$first->id, $second->id])
        ->and($report->rows($property, $filters, []))->toBe([]);
});

test('a row key outside the property or the dates is ignored', function () {
    [, $property] = reportSetup();
    [, $other] = reportSetup();
    $foreign = arrivingUnit($other);
    $later = arrivingUnit($property, '2026-10-20');

    expect(app(ArrivalsReport::class)->rows($property, new ReportFilters('2026-10-10', '2026-10-10'), [$foreign->id, $later->id]))->toBe([]);
});

test('rows are sorted and paged on the server', function () {
    [$user, $property] = reportSetup();

    foreach (range(1, 26) as $number) {
        $unit = arrivingUnit($property);
        $guest = Guest::factory()->create(['property_id' => $property->id, 'full_name' => sprintf('Guest %02d', $number)]);
        UnitGuest::factory()->primary()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $guest->id]);
    }

    $this->actingAs($user)->get(arrivalsUrl($property, '?sort=-guest'))->assertInertia(fn (Assert $page) => $page
        ->where('sort', '-guest')
        ->has('rows.data', 25)
        ->where('rows.meta.total', 26)
        ->where('rows.meta.last_page', 2)
        ->where('rows.data.0.guest', 'Guest 26'));

    $this->actingAs($user)->get(arrivalsUrl($property, '?sort=guest&page=2'))->assertInertia(fn (Assert $page) => $page
        ->has('rows.data', 1)
        ->where('rows.meta.current_page', 2)
        ->where('rows.data.0.guest', 'Guest 26'));
});

test('an unknown sort falls back to the arrival date', function () {
    [$user, $property] = reportSetup();
    arrivingUnit($property, '2026-10-12');
    arrivingUnit($property, '2026-10-11');

    $this->actingAs($user)->get(arrivalsUrl($property, '?from=2026-10-10&to=2026-10-12&sort=bogus'))->assertInertia(fn (Assert $page) => $page
        ->where('sort', 'arrival')
        ->where('rows.data.0.arrival', '2026-10-11')
        ->where('rows.data.1.arrival', '2026-10-12'));
});

test('the arrivals report is in the registry with its columns', function () {
    $keys = array_map(fn ($column): string => $column->key, ReportKey::Arrivals->columns());
    $visible = array_map(fn ($column): string => $column->key, array_filter(ReportKey::Arrivals->columns(), fn ($column): bool => $column->defaultVisible));

    expect($keys)->toBe(['reservation', 'guest', 'phone', 'arrival', 'arrival_time', 'departure', 'departure_time', 'boat', 'pick_up', 'drop_off', 'nights', 'unit', 'room_type', 'room', 'rate', 'rate_plan', 'meal_plan', 'guests', 'adults', 'children', 'company', 'source', 'market_segment', 'sales_person', 'booked_by', 'status', 'total', 'paid', 'billed', 'balance', 'housekeeping_remarks', 'dietary_remarks', 'package_remarks', 'payment_remarks'])
        ->and(array_values($visible))->toBe(['reservation', 'guest', 'arrival', 'arrival_time', 'boat', 'nights', 'unit', 'status', 'total', 'paid', 'balance'])
        ->and(ReportKey::Arrivals->maxRangeDays())->toBe(31)
        ->and(ReportKey::Arrivals->report())->toBeInstanceOf(ArrivalsReport::class);
});

test('the default roles that get reports.view', function () {
    expect(DefaultRoleEnum::Owner->permissions())->toContain(PermissionEnum::ReportsView)
        ->and(DefaultRoleEnum::Manager->permissions())->toContain(PermissionEnum::ReportsView)
        ->and(DefaultRoleEnum::Finance->permissions())->toContain(PermissionEnum::ReportsView)
        ->and(DefaultRoleEnum::FrontDesk->permissions())->not->toContain(PermissionEnum::ReportsView)
        ->and(DefaultRoleEnum::Housekeeping->permissions())->not->toContain(PermissionEnum::ReportsView);
});

test('the Reports navigation groups the reports by category and needs reports.view', function () {
    [$manager, $property] = reportSetup();
    [$front, $frontProperty] = reportSetup(DefaultRoleEnum::FrontDesk);

    $this->actingAs($manager)->get(arrivalsUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('navigation.active', 'reports')
        ->where('navigation.contexts', fn ($contexts) => collect($contexts)->firstWhere('key', 'reports') === [
            'key' => 'reports',
            'label' => 'Reports',
            'icon' => 'chart-column',
            'href' => "/p/{$property->code}/reports/guest-list",
            'groups' => [
                [
                    'label' => 'Front desk',
                    'items' => [
                        ['title' => 'Guest list', 'href' => "/p/{$property->code}/reports/guest-list", 'icon' => 'users', 'external' => false, 'active' => true, 'action' => null, 'badge' => null],
                        ['title' => 'Housekeeping', 'href' => "/p/{$property->code}/reports/housekeeping", 'icon' => 'spray-can', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Police report', 'href' => "/p/{$property->code}/reports/police-report", 'icon' => 'id-card', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                    ],
                ],
                [
                    'label' => 'Revenue',
                    'items' => [
                        ['title' => 'Daily report', 'href' => "/p/{$property->code}/reports/daily-report", 'icon' => 'calculator', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Rooms on books', 'href' => "/p/{$property->code}/reports/rooms-on-books", 'icon' => 'calendar-range', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Occupancy', 'href' => "/p/{$property->code}/reports/occupancy", 'icon' => 'percent', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'History & forecast', 'href' => "/p/{$property->code}/reports/history-forecast", 'icon' => 'chart-gantt', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Revenue', 'href' => "/p/{$property->code}/reports/revenue", 'icon' => 'chart-column', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Tax', 'href' => "/p/{$property->code}/reports/tax", 'icon' => 'landmark', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Non-national guests', 'href' => "/p/{$property->code}/reports/non-national-guests", 'icon' => 'users', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Booking performance', 'href' => "/p/{$property->code}/reports/booking-performance", 'icon' => 'activity', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                    ],
                ],
                [
                    'label' => 'Finance',
                    'items' => [
                        ['title' => 'Payments', 'href' => "/p/{$property->code}/reports/payments", 'icon' => 'credit-card', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Folio ledger', 'href' => "/p/{$property->code}/reports/folio-ledger", 'icon' => 'receipt', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Outstanding balance', 'href' => "/p/{$property->code}/reports/outstanding-balance", 'icon' => 'wallet', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Deposit liability', 'href' => "/p/{$property->code}/reports/deposit-liability", 'icon' => 'shield', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Invoice summary', 'href' => "/p/{$property->code}/reports/invoice-summary", 'icon' => 'file-text', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                        ['title' => 'Agent payments due', 'href' => "/p/{$property->code}/reports/agent-payments", 'icon' => 'wallet', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                    ],
                ],
                [
                    'label' => 'Kitchen',
                    'items' => [
                        ['title' => 'Meal counts', 'href' => "/p/{$property->code}/reports/meal-counts", 'icon' => 'utensils', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                    ],
                ],
                [
                    'label' => 'Audit',
                    'items' => [
                        ['title' => 'Night audit history', 'href' => "/p/{$property->code}/reports/night-audit-history", 'icon' => 'moon', 'external' => false, 'active' => false, 'action' => null, 'badge' => null],
                    ],
                ],
            ],
        ]));

    $this->actingAs($front)->get(route('dashboard', $frontProperty->code))->assertInertia(fn (Assert $page) => $page
        ->where('navigation.contexts', fn ($contexts) => collect($contexts)->doesntContain('key', 'reports')));
});

test('the split columns hold the room type, the room, the guest counts and the arrival time, and are hidden by default', function () {
    [, $property] = reportSetup();
    $assigned = arrivingUnit($property, '2026-10-10', ['adults' => 2, 'children' => 1, 'arrival_time' => '14:30:00']);
    $room = Room::factory()->for($property)->create(['room_type_id' => $assigned->room_type_id, 'number' => '204']);
    UnitNight::factory()->create(['reservation_unit_id' => $assigned->id, 'date' => '2026-10-10', 'room_id' => $room->id]);
    $unassigned = arrivingUnit($property, '2026-10-10', ['adults' => 1, 'children' => 0]);

    $rows = collect(app(ArrivalsReport::class)->rows($property, new ReportFilters('2026-10-10', '2026-10-10')))->keyBy('key');
    $withRoom = $rows[$assigned->id];
    $withoutRoom = $rows[$unassigned->id];

    expect($withRoom->unit)->toBe("{$assigned->roomType->name} / 204")
        ->and($withRoom->cells())->toMatchArray(['room_type' => $assigned->roomType->name, 'room' => '204', 'guests' => '2 / 1', 'adults' => '2', 'children' => '1', 'arrival_time' => '14:30'])
        ->and($withRoom->values())->toMatchArray(['room_type' => $assigned->roomType->name, 'room' => '204', 'adults' => 2, 'children' => 1, 'arrival_time' => '14:30'])
        ->and($withoutRoom->room)->toBeNull()
        ->and($withoutRoom->cells()['room'])->toBe('')
        ->and($withoutRoom->unit)->toBe($unassigned->roomType->name);

    $defaults = collect(ReportKey::Arrivals->columns())->mapWithKeys(fn ($column): array => [$column->key => $column->defaultVisible]);

    expect($defaults->only(['room_type', 'room', 'adults', 'children'])->contains(true))->toBeFalse()
        ->and($defaults['arrival_time'])->toBeTrue()
        ->and($defaults['unit'])->toBeTrue()
        ->and($defaults['guests'])->toBeFalse();
});

test('the Tanini columns show the stay, rate, meals, attribution and remarks of the booking', function () {
    [$user, $property] = reportSetup();
    $segment = MarketSegment::factory()->for($property)->create(['name' => 'Leisure']);
    $seller = User::factory()->for($property)->create(['name' => 'Jane']);
    $unit = arrivingUnit($property, attributes: ['departure_time' => '11:00'], reservation: [
        'market_segment_id' => $segment->id,
        'sales_person_id' => $seller->id,
        'created_by' => $user->id,
    ]);
    $unit->ratePlan->forceFill(['name' => 'Full Board'])->save();
    UnitNight::factory()->create(['reservation_unit_id' => $unit->id, 'date' => '2026-10-10', 'amount' => '100.00']);
    UnitNight::factory()->create(['reservation_unit_id' => $unit->id, 'date' => '2026-10-11', 'base_amount' => '100.75', 'amount' => '100.75']);
    foreach ([['Dinner', '19:00', '21:00'], ['Breakfast', '07:00', '10:00']] as [$meal, $startsAt, $endsAt]) {
        RatePlanInclusion::factory()->for($unit->ratePlan)->create([
            'meal_period_id' => MealPeriod::factory()->for($property)->create(['name' => $meal, 'starts_at' => $startsAt, 'ends_at' => $endsAt])->id,
        ]);
    }
    ReservationRemark::factory()->for($unit->reservation)->create(['kind' => RemarkKind::Dietary, 'body' => 'Allergic to prawn']);

    $row = app(ArrivalsReport::class)->rows($property, new ReportFilters('2026-10-10', '2026-10-10'))[0];

    expect($row->cells())->toMatchArray([
        'departure' => '12 Oct 2026',
        'departure_time' => '11:00',
        'rate' => '100.38',
        'rate_plan' => 'Full Board',
        'meal_plan' => 'Breakfast, Dinner',
        'source' => $unit->reservation->bookingSource->name,
        'market_segment' => 'Leisure',
        'sales_person' => 'Jane',
        'booked_by' => $user->name,
        'housekeeping_remarks' => '',
        'dietary_remarks' => 'Allergic to prawn',
    ]);
});

test('a booking without the new fields leaves those cells empty', function () {
    [, $property] = reportSetup();
    arrivingUnit($property);

    $row = app(ArrivalsReport::class)->rows($property, new ReportFilters('2026-10-10', '2026-10-10'))[0];

    expect($row->cells())->toMatchArray([
        'rate' => '0.00',
        'meal_plan' => '',
        'market_segment' => '',
        'sales_person' => '',
        'payment_remarks' => '',
    ]);
});

test('the arrivals rows cost the same number of queries however many bookings fill the new columns', function () {
    [$user, $property] = reportSetup();
    $segment = MarketSegment::factory()->for($property)->create();
    $meal = MealPeriod::factory()->for($property)->create(['starts_at' => '07:00', 'ends_at' => '10:00']);
    $booking = function () use ($property, $segment, $user, $meal): void {
        $unit = arrivingUnit($property, reservation: ['market_segment_id' => $segment->id, 'sales_person_id' => $user->id, 'created_by' => $user->id]);
        UnitNight::factory()->create(['reservation_unit_id' => $unit->id, 'date' => '2026-10-10']);
        RatePlanInclusion::factory()->for($unit->ratePlan)->create(['meal_period_id' => $meal->id]);
        ReservationRemark::factory()->for($unit->reservation)->create();
    };
    $count = function () use ($property): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(ArrivalsReport::class)->rows($property, new ReportFilters('2026-10-10', '2026-10-10'));
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $booking();
    Model::preventLazyLoading();

    try {
        $count();
        $few = $count();

        foreach (range(1, 3) as $ignored) {
            $booking();
        }

        $many = $count();
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($many)->toBe($few)->and($few)->toBeLessThanOrEqual(17);
});

test('with Transfers on, Pick-up and Drop-off show the road transfers of the room, and are hidden by default', function () {
    [, $property] = reportSetup();
    Feature::for($property)->activate(Transportation::class, ['road']);
    $unit = arrivingUnit($property);
    $place = fn (string $where, bool $out = false): TransportRoute => TransportRoute::factory()->for($property)->road()->create(['place' => $where]);
    UnitTransportLeg::factory()->road()->create(['property_id' => $property->id, 'reservation_unit_id' => $unit->id, 'transport_route_id' => $place('Sandakan Airport')->id, 'pickup_time' => '10:30', 'flight_number' => 'AK 6231', 'charge_type' => TransportChargeType::PerPerson]);
    UnitTransportLeg::factory()->road()->create(['property_id' => $property->id, 'reservation_unit_id' => $unit->id, 'direction' => TransportDirection::Out, 'transport_route_id' => $place('Sepilok jetty', true)->id, 'pickup_time' => '08:00', 'flight_number' => null, 'charge_type' => TransportChargeType::Included]);
    arrivingUnit($property);

    $rows = app(ArrivalsReport::class)->rows($property, new ReportFilters('2026-10-10', '2026-10-10'));
    $cells = collect($rows)->keyBy('key');

    expect($cells[$unit->id]->cells())->toMatchArray(['pick_up' => '10:30 · Sandakan Airport · AK 6231 · Shared', 'drop_off' => '08:00 · Sepilok jetty · In package'])
        ->and(collect($rows)->reject(fn ($row) => $row->key === $unit->id)->first()->cells())->toMatchArray(['pick_up' => '', 'drop_off' => ''])
        ->and(collect(ReportKey::Arrivals->columns())->whereIn('key', ['pick_up', 'drop_off'])->every(fn ($column) => ! $column->defaultVisible && $column->transportMode === TransportMode::Road))->toBeTrue();
});
