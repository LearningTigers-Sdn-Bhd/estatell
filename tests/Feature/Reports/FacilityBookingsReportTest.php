<?php

use App\Data\Reports\ReportFilters;
use App\Enums\FacilityBookingStatus;
use App\Enums\PermissionEnum;
use App\Enums\RemarkKind;
use App\Enums\ReportKey;
use App\Enums\UnitStatus;
use App\Features\Facilities;
use App\Models\FacilityBoat;
use App\Models\FacilityGuide;
use App\Models\FacilitySlotCrew;
use App\Models\Guest;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Models\UnitGuest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/FacilityReportSetup.php';

test('rows go by date, facility and time, name the guest or event, and each session totals its places', function () {
    $setup = facilityReportSetup();
    $hall = facilityReportBooking($setup, $setup['hall'], true, ['starts_at' => '18:00', 'ends_at' => '23:00', 'unit_amount' => '500.00']);
    $guest = facilityReportBooking($setup, $setup['walk'], false, ['quantity' => 2, 'notes' => 'Bring torches']);
    $group = facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 15, 'status' => FacilityBookingStatus::Tentative]);
    facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 5, 'status' => FacilityBookingStatus::Cancelled]);
    $nextDay = facilityReportBooking($setup, $setup['walk'], false, ['booking_date' => '2026-10-14']);
    $report = ReportKey::FacilityBookings->report();
    $filters = new ReportFilters('2026-10-14', '2026-10-15');

    $rows = $report->rows($setup['property'], $filters);
    $sections = $report->sections($rows, $filters);

    expect(array_map(fn ($row): int => $row->key, $rows))->toBe([$nextDay->id, $guest->id, $group->id, $hall->id])
        ->and($rows[1]->owner)->toBe($setup['reservation']->booker->full_name)
        ->and($rows[1]->ref)->toBe('12')
        ->and($rows[1]->amount)->toBe('80.00')
        ->and($rows[1]->cells()['notes'])->toBe('Bring torches')
        ->and($rows[2]->owner)->toBe('Borneo Trails group')
        ->and($rows[2]->ref)->toBe($setup['event']->number)
        ->and($rows[2]->status->label)->toBe('Tentative')
        ->and(array_map(fn ($section): array => [$section->title, $section->subtotal], $sections))->toBe([
            ['Night Walk · 14 Oct · 20:00–22:00', '1 / 20 people'],
            ['Night Walk · 15 Oct · 20:00–22:00', '17 / 20 people'],
            ['Riverside Hall · 15 Oct · 18:00–23:00', '1 / 1 item'],
        ]);
});

test('picked facilities and statuses filter the rows, and a picked Cancelled booking does not count in the total', function () {
    $setup = facilityReportSetup();
    facilityReportBooking($setup, $setup['hall'], true);
    $confirmed = facilityReportBooking($setup, $setup['walk'], false, ['quantity' => 2]);
    $cancelled = facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 5, 'status' => FacilityBookingStatus::Cancelled]);
    $report = ReportKey::FacilityBookings->report();
    $filters = new ReportFilters('2026-10-15', '2026-10-15', facilityIds: [$setup['walk']->id], facilityStatuses: ['confirmed', 'cancelled']);

    $rows = $report->rows($setup['property'], $filters);

    expect(array_map(fn ($row): int => $row->key, $rows))->toBe([$confirmed->id, $cancelled->id])
        ->and($report->sections($rows, $filters)[0]->subtotal)->toBe('2 / 20 people');
});

test('the page reads the filters from the URL, and the report is a 404 with the Facilities feature off', function () {
    $setup = facilityReportSetup();
    facilityReportBooking($setup, $setup['walk'], false);
    $viewer = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReportsView])->create();
    $url = "/p/{$setup['property']->code}/reports/facility-bookings";

    $this->actingAs($viewer)->get($url.'?from=2026-10-15&to=2026-10-15&facilities='.$setup['walk']->id.',abc&statuses=cancelled,nope')->assertInertia(fn (Assert $page) => $page
        ->component('reports/facility-bookings')
        ->where('facilities', [(string) $setup['walk']->id])
        ->where('statuses', ['cancelled'])
        ->has('rows.data', 0));

    $this->actingAs($viewer)->get($url.'?from=2026-10-15&to=2026-10-15')->assertInertia(fn (Assert $page) => $page
        ->where('statuses', ['tentative', 'confirmed'])
        ->has('rows.data', 1)
        ->has('sections', 1)
        ->where('facilityOptions.0.name', 'Night Walk'));

    Feature::for($setup['property'])->deactivate(Facilities::class);

    $this->actingAs($viewer)->get($url)->assertNotFound();
});

test('the Activities and Facilities tabs keep one kind, with only that kind in the Facility filter', function () {
    $setup = facilityReportSetup();
    $walk = facilityReportBooking($setup, $setup['walk'], false);
    $hall = facilityReportBooking($setup, $setup['hall'], true);
    $viewer = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReportsView])->create();
    $url = "/p/{$setup['property']->code}/reports/facility-bookings?from=2026-10-15&to=2026-10-15";

    $this->actingAs($viewer)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'all')
        ->where('tabs', fn ($tabs) => collect($tabs)->pluck('value')->all() === ['all', 'activities', 'facilities']
            && str_contains($tabs[1]['href'], 'tab=activities') && str_contains($tabs[1]['href'], 'from=2026-10-15'))
        ->where('rows.data', fn ($rows) => collect($rows)->pluck('key')->sort()->values()->all() === collect([$walk->id, $hall->id])->sort()->values()->all())
        ->where('facilityOptions', fn ($options) => collect($options)->map(fn ($option) => [$option['name'], $option['kind'], $option['available']])->all() === [
            ['Night Walk', 'activity', true],
            ['Riverside Hall', 'facility', true],
        ]));

    $this->actingAs($viewer)->get($url.'&tab=activities')->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'activities')
        ->where('rows.data', fn ($rows) => collect($rows)->pluck('key')->all() === [$walk->id])
        ->where('facilityOptions', fn ($options) => collect($options)->pluck('id')->all() === [$setup['walk']->id]));

    $this->actingAs($viewer)->get($url.'&tab=facilities')->assertInertia(fn (Assert $page) => $page
        ->where('rows.data', fn ($rows) => collect($rows)->pluck('key')->all() === [$hall->id])
        ->where('facilityOptions', fn ($options) => collect($options)->pluck('id')->all() === [$setup['hall']->id]));

    $this->actingAs($viewer)->get($url.'&tab=nope')->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'all')
        ->has('rows.data', 2));
});

test('a property with only one kind gets no tabs', function () {
    $setup = facilityReportSetup();
    $setup['walk']->delete();

    $this->actingAs($setup['owner'])->get("/p/{$setup['property']->code}/reports/facility-bookings")
        ->assertInertia(fn (Assert $page) => $page->where('tabs', []));
});

test('the spreadsheet of a tab keeps only its kind', function () {
    $setup = facilityReportSetup();
    facilityReportBooking($setup, $setup['walk'], false);
    facilityReportBooking($setup, $setup['hall'], true);

    $response = $this->actingAs($setup['owner'])->post("/p/{$setup['property']->code}/reports/facility-bookings/spreadsheet", [
        'from' => '2026-10-15',
        'to' => '2026-10-15',
        'tab' => 'facilities',
        'format' => 'csv',
    ])->assertOk();
    $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", ltrim($response->streamedContent(), "\xEF\xBB\xBF")))));

    expect($rows)->toHaveCount(2)
        ->and($rows[1][2])->toBe('Riverside Hall');
});

test('the spreadsheet keeps the date column and the filters', function () {
    $setup = facilityReportSetup();
    facilityReportBooking($setup, $setup['walk'], false, ['quantity' => 2]);
    facilityReportBooking($setup, $setup['hall'], true);

    $response = $this->actingAs($setup['owner'])->post("/p/{$setup['property']->code}/reports/facility-bookings/spreadsheet", [
        'from' => '2026-10-15',
        'to' => '2026-10-15',
        'facilities' => (string) $setup['walk']->id,
        'format' => 'csv',
    ])->assertOk();
    $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", ltrim($response->streamedContent(), "\xEF\xBB\xBF")))));

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toBe(['Date', 'Time', 'Facility', 'Guest / event', 'Guests', 'Room / no.', 'Qty', 'Status', 'Dietary remarks', 'Phone'])
        ->and([...array_slice($rows[1], 0, 4), ...array_slice($rows[1], 5, 4)])->toBe(['2026-10-15', '20:00–22:00', 'Night Walk', $setup['reservation']->booker->full_name, '12', '2', 'Confirmed', ''])
        ->and($rows[1][4])->toStartWith($setup['reservation']->booker->full_name);
});

test('a guest\'s dietary remark shows on the participant list, and an event has none', function () {
    $setup = facilityReportSetup();
    ReservationRemark::factory()->for($setup['reservation'])->create(['kind' => RemarkKind::Dietary, 'body' => 'Vegetarian, no nuts']);
    ReservationRemark::factory()->for($setup['reservation'])->create(['kind' => RemarkKind::Housekeeping, 'body' => 'Extra towels']);
    $guest = facilityReportBooking($setup, $setup['walk'], false);
    $group = facilityReportBooking($setup, $setup['walk'], true);

    $rows = collect(ReportKey::FacilityBookings->report()->rows($setup['property'], new ReportFilters('2026-10-15', '2026-10-15')))->keyBy('key');

    expect($rows[$guest->id]->cells()['dietary'])->toBe('Vegetarian, no nuts')
        ->and($rows[$group->id]->cells()['dietary'])->toBe('')
        ->and(collect(ReportKey::FacilityBookings->columns())->firstWhere('key', 'dietary')->defaultVisible)->toBeTrue();
});

test('the participant list names everyone in the booking\'s live rooms, with nationality and age, and counts the rest', function () {
    $setup = facilityReportSetup();
    $unit = $setup['reservation']->units()->sole();
    $unit->update(['adults' => 2, 'children' => 1]);
    $lead = Guest::factory()->create(['property_id' => $setup['property']->id, 'full_name' => 'Hannah Müller', 'nationality_code' => 'DE', 'date_of_birth' => '1992-03-01']);
    $child = Guest::factory()->create(['property_id' => $setup['property']->id, 'full_name' => 'Mia Müller', 'nationality_code' => 'DE', 'date_of_birth' => '2018-11-20']);
    UnitGuest::factory()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $child->id, 'is_primary' => false]);
    UnitGuest::factory()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $lead->id, 'is_primary' => true]);
    $cancelled = ReservationUnit::factory()->for($setup['reservation'])->create(['status' => UnitStatus::Cancelled, 'adults' => 4, 'arrival_date' => '2026-10-14', 'departure_date' => '2026-10-16']);
    UnitGuest::factory()->create(['reservation_unit_id' => $cancelled->id, 'guest_id' => Guest::factory()->create(['property_id' => $setup['property']->id, 'full_name' => 'Gone Guest'])->id]);
    $guest = facilityReportBooking($setup, $setup['walk'], false, ['quantity' => 3]);
    $group = facilityReportBooking($setup, $setup['walk'], true);

    $rows = collect(ReportKey::FacilityBookings->report()->rows($setup['property'], new ReportFilters('2026-10-15', '2026-10-15')))->keyBy('key');

    expect($rows[$guest->id]->cells()['party'])->toBe('Hannah Müller (DE, 34) · Mia Müller (DE, 7) · +1 not named')
        ->and($rows[$group->id]->cells()['party'])->toBe('');
});

test('the guide, boatman and boat of each session show in their own columns, on screen and in the spreadsheet', function () {
    $setup = facilityReportSetup();
    $setup['walk']->update(['needs_guide' => true, 'needs_boat' => true]);
    $crew = new FacilitySlotCrew([
        'facility_id' => $setup['walk']->id,
        'slot_date' => '2026-10-15',
        'starts_at' => '20:00:00',
        'ends_at' => '22:00:00',
        'facility_guide_id' => FacilityGuide::factory()->for($setup['property'])->create(['name' => 'Jamil'])->id,
        'facility_boatman_id' => FacilityGuide::factory()->for($setup['property'])->create(['name' => 'Rosli'])->id,
        'facility_boat_id' => FacilityBoat::factory()->for($setup['property'])->create(['name' => 'Kingfisher'])->id,
    ]);
    $crew->forceFill(['property_id' => $setup['property']->id])->save();
    $walk = facilityReportBooking($setup, $setup['walk'], false);
    $hall = facilityReportBooking($setup, $setup['hall'], true, ['starts_at' => '18:00', 'ends_at' => '23:00']);

    $rows = collect(ReportKey::FacilityBookings->report()->rows($setup['property'], new ReportFilters('2026-10-15', '2026-10-15')))->keyBy('key');
    $response = $this->actingAs($setup['owner'])->post("/p/{$setup['property']->code}/reports/facility-bookings/spreadsheet", [
        'from' => '2026-10-15',
        'to' => '2026-10-15',
        'format' => 'csv',
    ])->assertOk();
    $csv = array_map('str_getcsv', array_values(array_filter(explode("\n", ltrim($response->streamedContent(), "\xEF\xBB\xBF")))));

    expect(array_intersect_key($rows[$walk->id]->cells(), array_flip(['guide', 'boatman', 'boat'])))->toBe(['guide' => 'Jamil', 'boatman' => 'Rosli', 'boat' => 'Kingfisher'])
        ->and(array_intersect_key($rows[$hall->id]->cells(), array_flip(['guide', 'boatman', 'boat'])))->toBe(['guide' => '', 'boatman' => '', 'boat' => ''])
        ->and(array_slice($csv[0], 2, 4))->toBe(['Facility', 'Guide', 'Boatman', 'Boat'])
        ->and(array_slice($csv[1], 2, 4))->toBe(['Night Walk', 'Jamil', 'Rosli', 'Kingfisher']);
});

test('a property with no activity that needs a guide or a boat has no crew columns', function () {
    $setup = facilityReportSetup();
    $keys = fn (): array => array_column(ReportKey::FacilityBookings->columnsFor($setup['property']), 'key');

    expect($keys())->not->toContain('guide', 'boatman', 'boat');

    $setup['walk']->update(['needs_boat' => true]);

    expect($keys())->toContain('guide', 'boatman', 'boat');
});

test('Booked on keeps the room or the non-room bookings, and each session still shows its full total', function () {
    $setup = facilityReportSetup();
    $guest = facilityReportBooking($setup, $setup['walk'], false, ['quantity' => 2]);
    $group = facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 15]);
    facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 5, 'status' => FacilityBookingStatus::Cancelled]);
    $viewer = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReportsView])->create();
    $url = "/p/{$setup['property']->code}/reports/facility-bookings?from=2026-10-15&to=2026-10-15";

    $this->actingAs($viewer)->get($url.'&owner=event')->assertInertia(fn (Assert $page) => $page
        ->where('bookingOwner', 'event')
        ->where('rows.data', fn ($rows) => collect($rows)->pluck('key')->all() === [$group->id])
        ->where('sections.0.subtotal', '17 / 20 people'));

    $this->actingAs($viewer)->get($url.'&owner=room&tab=activities')->assertInertia(fn (Assert $page) => $page
        ->where('rows.data', fn ($rows) => collect($rows)->pluck('key')->all() === [$guest->id])
        ->where('sections.0.subtotal', '17 / 20 people')
        ->where('tabs.0.href', fn (string $href) => str_contains($href, 'owner=room')));

    $this->actingAs($viewer)->get($url.'&owner=nope')->assertInertia(fn (Assert $page) => $page
        ->where('bookingOwner', '')
        ->has('rows.data', 2));
});

test('the spreadsheet keeps the Booked on choice', function () {
    $setup = facilityReportSetup();
    facilityReportBooking($setup, $setup['walk'], false);
    facilityReportBooking($setup, $setup['walk'], true);

    $response = $this->actingAs($setup['owner'])->post("/p/{$setup['property']->code}/reports/facility-bookings/spreadsheet", [
        'from' => '2026-10-15',
        'to' => '2026-10-15',
        'owner' => 'event',
        'format' => 'csv',
    ])->assertOk();
    $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", ltrim($response->streamedContent(), "\xEF\xBB\xBF")))));

    expect($rows)->toHaveCount(2)
        ->and($rows[1][3])->toBe('Borneo Trails group');
});
