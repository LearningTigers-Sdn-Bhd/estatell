<?php

require_once __DIR__.'/../Support/GroupSetup.php';

use App\Actions\Staff\GrantPropertyAccess;
use App\Enums\DefaultRoleEnum;
use App\Models\BusinessDate;
use App\Models\Guest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Role;
use App\Models\User;
use App\Services\Group\GroupReservationExport;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReservationsReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

function groupReservationsUrl(Property $property, string $query = ''): string
{
    return route('group.reservations', $property->property_group_id).$query;
}

function groupBooking(Property $property, array $setup, string $key, string $guestName, string $arrival = '2026-10-20'): Reservation
{
    $guest = Guest::factory()->create(['property_id' => $property->id, 'full_name' => $guestName]);
    $reservation = Reservation::factory()->create(['property_id' => $property->id, 'booker_guest_id' => $guest->id]);
    ReservationUnit::factory()->for($reservation)->withNights()->create(['room_type_id' => $setup['roomTypes'][$key]->id, 'arrival_date' => $arrival, 'departure_date' => date('Y-m-d', strtotime($arrival.' +2 days'))]);

    return $reservation;
}

test('the list shows every property\'s bookings from the business date, under one heading per property, by arrival', function () {
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    groupBooking($setup['sepilok'], $setup, 'sepilok', 'Ann Lee', '2026-10-15');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Cal Ng', '2026-10-25');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Ben Tan', '2026-10-18');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Old Stay', '2026-09-01');

    $this->actingAs($setup['manager'])->get(groupReservationsUrl($setup['sepilok']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('group/reservations')
            ->where('filters.stay.from', '2026-10-14')
            ->where('openView.key', 'all')
            ->has('views', 5)
            ->where('views.0.count', 3)
            ->has('reservations.data', 3)
            ->where('groupBy', 'property')
            ->where('reservations.data.0.title', 'Ben Tan')
            ->where('reservations.data.0.propertyCode', $setup['kinabatangan']->code)
            ->where('reservations.data.1.title', 'Cal Ng')
            ->where('reservations.data.2.title', 'Ann Lee')
            ->where('reservations.data.2.propertyName', 'Tanini Sepilok')
            ->has('groups', 2)
            ->where('groups.0.label', 'Tanini Kinabatangan')
            ->where('groups.0.reservations', 2)
            ->where('groups.1.label', 'Tanini Sepilok')
            ->where('layout.columns.0.key', 'property')
            ->where('businessDates', [])
            ->where('sources', [])
            ->has('properties', 2));
});

test('a search finds a guest at any property and on any date, and the property filter narrows it', function () {
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    groupBooking($setup['sepilok'], $setup, 'sepilok', 'Carla Wong', '2026-09-01');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Carla Wong', '2026-11-05');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Dan Lim');

    $this->actingAs($setup['manager'])->get(groupReservationsUrl($setup['sepilok'], '?filter[search]=carla'))
        ->assertInertia(fn (Assert $page) => $page->where('filters.stay.mode', 'all')->has('reservations.data', 2));

    $this->get(groupReservationsUrl($setup['sepilok'], '?filter[search]=carla&filter[property]='.$setup['kinabatangan']->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('property', $setup['kinabatangan']->code)
            ->has('reservations.data', 1)
            ->where('reservations.data.0.propertyCode', $setup['kinabatangan']->code)
            ->has('sources', fn (Assert $sources) => $sources->etc()));
});

test('the property\'s own filters apply only once one property is picked', function () {
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    $ann = groupBooking($setup['sepilok'], $setup, 'sepilok', 'Ann Lee');
    groupBooking($setup['sepilok'], $setup, 'sepilok', 'Bea Ong');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Cal Ng');
    $source = (string) $ann->booking_source_id;

    $this->actingAs($setup['manager'])->get(groupReservationsUrl($setup['sepilok'], '?filter[source]='.$source))
        ->assertInertia(fn (Assert $page) => $page->where('filters.sources', [])->has('reservations.data', 3));

    $this->get(groupReservationsUrl($setup['sepilok'], '?filter[source]='.$source.'&filter[property]='.$setup['sepilok']->code))
        ->assertInertia(fn (Assert $page) => $page->where('filters.sources', [$source])->where('reservations.data.0.title', 'Ann Lee'));
});

test('today is each property\'s own business date', function () {
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    BusinessDate::query()->where('property_id', $setup['kinabatangan']->id)->update(['date' => '2026-10-13']);
    groupBooking($setup['sepilok'], $setup, 'sepilok', 'Ann Lee', '2026-10-14');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Ben Tan', '2026-10-13');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Cal Ng', '2026-10-14');

    $this->actingAs($setup['manager'])->get(groupReservationsUrl($setup['sepilok'], '?filter[tab]=arrivals'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('reservations.data', 2)
            ->where('reservations.data.0.title', 'Ben Tan')
            ->where('reservations.data.1.title', 'Ann Lee')
            ->has('businessDates', 2));

    $this->get(groupReservationsUrl($setup['sepilok'], '?filter[tab]=arrivals&filter[day]=2026-10-14'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('reservations.data', 2)
            ->where('reservations.data.0.title', 'Cal Ng'));
});

test('a field whose values belong to a property has its own groups at each property', function () {
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    $setup['roomTypes']['sepilok']->update(['name' => 'Deluxe']);
    $setup['roomTypes']['kinabatangan']->update(['name' => 'Deluxe']);
    groupBooking($setup['sepilok'], $setup, 'sepilok', 'Ann Lee', '2026-10-14');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Ben Tan', '2026-10-14');

    $this->actingAs($setup['manager'])->get(groupReservationsUrl($setup['sepilok'], '?group_by=room_type'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('groupBy', 'room_type')
            ->has('groups', 2)
            ->where('groups.0.label', 'Tanini Kinabatangan · Deluxe')
            ->where('groups.1.label', 'Tanini Sepilok · Deluxe'));

    $this->get(groupReservationsUrl($setup['sepilok'], '?group_by=status'))
        ->assertInertia(fn (Assert $page) => $page->has('groups', 1)->where('groups.0.label', 'Confirmed')->where('groups.0.reservations', 2));

    $this->get(groupReservationsUrl($setup['sepilok'], '?group_by=room_type&filter[property]='.$setup['sepilok']->code))
        ->assertInertia(fn (Assert $page) => $page->has('groups', 1)->where('groups.0.label', 'Deluxe'));

    $this->get(groupReservationsUrl($setup['sepilok'], '?group_by=none'))
        ->assertInertia(fn (Assert $page) => $page->where('groupBy', 'none')->where('groups', []));
});

test('a property whose role does not show reservations is left out, and guest names follow the role', function () {
    $setup = liveGroupSetup();
    $noGuests = Role::query()->create(['property_id' => $setup['kinabatangan']->id, 'name' => 'Bookings only']);
    $noGuests->givePermissionTo('reservations.view');
    app(GrantPropertyAccess::class)($setup['kinabatanganOwner'], $setup['kinabatangan'], $setup['manager'], $noGuests);
    $hidden = groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Hidden Name');

    $this->actingAs($setup['manager'])->get(groupReservationsUrl($setup['sepilok'], '?filter[search]=Hidden'))
        ->assertInertia(fn (Assert $page) => $page->has('reservations.data', 0));

    $this->get(groupReservationsUrl($setup['sepilok']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('reservations.data', 1)
            ->where('reservations.data.0.title', $hidden->reference)
            ->where('reservations.data.0.bookerName', '')
            ->where('reservations.data.0.bookerId', null));

    grantKinabatangan($setup, $setup['frontDesk'], DefaultRoleEnum::Housekeeping);
    $this->actingAs($setup['frontDesk'])->get(groupReservationsUrl($setup['sepilok']))
        ->assertInertia(fn (Assert $page) => $page->where('leftOut', ['Tanini Kinabatangan']));

    $housekeeper = User::factory()->for($setup['sepilok'])->withRole(DefaultRoleEnum::Housekeeping)->create();
    grantKinabatangan($setup, $housekeeper, DefaultRoleEnum::Housekeeping);
    $this->actingAs($housekeeper)->get(groupReservationsUrl($setup['sepilok']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('reservations.data', 0)->has('leftOut', 2));
});

/**
 * The rows of a CSV export, header first.
 *
 * @return list<list<string>>
 */
function groupExportCsv(string $content): array
{
    return array_map(str_getcsv(...), array_values(array_filter(explode("\n", trim(str_replace("\u{FEFF}", '', $content))))));
}

test('the export has the rows on screen with their property, as PDF, CSV and Excel', function () {
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    $ann = groupBooking($setup['sepilok'], $setup, 'sepilok', 'Ann Lee');
    $ben = groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Ben Tan');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Later Stay', '2026-12-20');
    $groupId = $setup['sepilok']->property_group_id;
    $dates = ['from' => '2026-10-14', 'to' => '2026-11-14'];

    $rows = groupExportCsv($this->actingAs($setup['manager'])
        ->post(route('group.reservations.export.spreadsheet', $groupId), [...$dates, 'format' => 'csv'])
        ->assertOk()
        ->streamedContent());

    expect(array_slice($rows[0], 0, 4))->toBe(['Group', 'Property', 'Reference', 'Booker'])
        ->and(array_map(fn (array $row): array => array_slice($row, 0, 4), array_slice($rows, 1)))->toBe([
            ['Tanini Kinabatangan', 'Tanini Kinabatangan', $ben->reference, 'Ben Tan'],
            [$setup['sepilok']->name, $setup['sepilok']->name, $ann->reference, 'Ann Lee'],
        ]);

    $picked = groupExportCsv($this->post(route('group.reservations.export.spreadsheet', $groupId), [...$dates, 'format' => 'csv', 'group_by' => 'none', 'filter' => ['property' => $setup['sepilok']->code]])
        ->assertOk()
        ->streamedContent());

    expect($picked[0][0])->toBe('Property')
        ->and(array_column(array_slice($picked, 1), 1))->toBe([$ann->reference]);

    $this->post(route('group.reservations.export.spreadsheet', $groupId), [...$dates, 'format' => 'xlsx'])->assertOk()->assertDownload();

    $pdf = $this->post(route('group.reservations.export.pdf', $groupId), $dates)->assertOk();

    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($pdf->getContent())->toStartWith('%PDF');
});

test('the export needs dates, at most 366 days, and hides guest names the role does not show', function () {
    $setup = liveGroupSetup();
    $noGuests = Role::query()->create(['property_id' => $setup['kinabatangan']->id, 'name' => 'Bookings only']);
    $noGuests->givePermissionTo('reservations.view');
    app(GrantPropertyAccess::class)($setup['kinabatanganOwner'], $setup['kinabatangan'], $setup['manager'], $noGuests);
    $hidden = groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Hidden Name');
    $url = route('group.reservations.export.spreadsheet', $setup['sepilok']->property_group_id);

    $this->actingAs($setup['manager'])->postJson($url, ['format' => 'csv'])->assertJsonValidationErrors(['from', 'to']);
    $this->postJson($url, ['format' => 'csv', 'from' => '2026-01-01', 'to' => '2027-01-02'])->assertJsonValidationErrors('to');

    $rows = groupExportCsv($this->post($url, ['format' => 'csv', 'from' => '2026-01-01', 'to' => '2027-01-01', 'group_by' => 'none'])->assertOk()->streamedContent());

    expect(array_slice($rows[1], 0, 3))->toBe(['Tanini Kinabatangan', $hidden->reference, ''])
        ->and(implode(',', array_merge(...$rows)))->not->toContain('Hidden Name');
});

test('an export with more rows than the limit is refused, not cut short', function () {
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    groupBooking($setup['sepilok'], $setup, 'sepilok', 'Ann Lee');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Ben Tan');
    app()->bind(GroupReservationExport::class, fn () => new GroupReservationExport(app(ReservationsReport::class), app(ReportLayoutResolver::class), rowLimit: 1));
    $groupId = $setup['sepilok']->property_group_id;
    $dates = ['from' => '2026-10-14', 'to' => '2026-11-14'];

    $this->actingAs($setup['manager'])
        ->postJson(route('group.reservations.export.spreadsheet', $groupId), [...$dates, 'format' => 'csv'])
        ->assertJsonValidationErrors(['to' => 'more than 1 rows']);
    $this->post(route('group.reservations.export.pdf', $groupId), $dates)->assertSessionHasErrors('to');
});

test('a page of bookings costs the same queries however many bookings it shows', function () {
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    $count = function () use ($setup): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($setup['manager'])->get(groupReservationsUrl($setup['sepilok']))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    groupBooking($setup['sepilok'], $setup, 'sepilok', 'One');
    groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Two');
    Model::preventLazyLoading();

    try {
        $count();
        $few = $count();
        groupBooking($setup['sepilok'], $setup, 'sepilok', 'Three');
        groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Four');
        $many = $count();
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($many)->toBe($few);
});

test('the side panel shows a booking of any property the role may view, with guests only for guests.view', function () {
    $setup = liveGroupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    $booking = groupBooking($setup['kinabatangan'], $setup, 'kinabatangan', 'Ben Tan');
    $noGuests = Role::query()->create(['property_id' => $setup['kinabatangan']->id, 'name' => 'Bookings only']);
    $noGuests->givePermissionTo('reservations.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($setup['kinabatanganOwner'])
        ->post(route('settings.staff.access.store', $setup['kinabatangan']->code), ['user_id' => $setup['frontDesk']->id, 'role_id' => $noGuests->id])
        ->assertSessionHasNoErrors();
    $url = fn (Property $property, Reservation $reservation): string => route('group.peek', [$setup['sepilok']->property_group_id, $property->code, $reservation->id]);

    $this->actingAs($setup['manager'])->getJson($url($setup['kinabatangan'], $booking))
        ->assertOk()
        ->assertJsonPath('reference', $booking->reference)
        ->assertJsonPath('booker', 'Ben Tan')
        ->assertJsonPath('propertyName', 'Tanini Kinabatangan')
        ->assertJsonPath('bookedOn', '2026-10-14')
        ->assertJsonPath('total', '200.00')
        ->assertJsonPath('paid', '0.00')
        ->assertJsonPath('billed', '0.00')
        ->assertJsonPath('units.0.party', fn (string $party) => str_starts_with($party, 'Ben Tan'))
        ->assertJsonPath('reservationUrl', route('reservations.show', [$setup['kinabatangan']->code, $booking->id], absolute: false));

    $this->getJson($url($setup['sepilok'], $booking))->assertNotFound();

    $this->actingAs($setup['frontDesk'])->getJson($url($setup['kinabatangan'], $booking))
        ->assertOk()
        ->assertJsonPath('booker', null)
        ->assertJsonPath('units.0.party', null)
        ->assertJsonPath('guestUrl', null);

    $housekeeper = User::factory()->for($setup['sepilok'])->withRole(DefaultRoleEnum::Manager)->create();
    grantKinabatangan($setup, $housekeeper, DefaultRoleEnum::Housekeeping);
    $this->actingAs($housekeeper)->getJson($url($setup['kinabatangan'], $booking))->assertNotFound();
});
