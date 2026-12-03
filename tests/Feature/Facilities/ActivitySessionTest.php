<?php

use App\Enums\FacilityBookingStatus;
use App\Enums\PermissionEnum;
use App\Enums\RemarkKind;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Facility;
use App\Models\FacilitySession;
use App\Models\ReservationRemark;
use App\Models\User;
use App\Services\Facilities\ActivitySessionBookings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/FacilityReportSetup.php';

/**
 * The facility report setup with a 20:00–22:00 session on the Night Walk.
 *
 * @return array<string, mixed>
 */
function activitySessionSetup(): array
{
    $setup = facilityReportSetup();
    FacilitySession::factory()->for($setup['walk'])->create(['starts_at' => '20:00', 'ends_at' => '22:00']);

    return $setup;
}

/** @param  array<string, mixed>  $setup */
function activitySessionUrl(array $setup, string $session): string
{
    return route('activities.index', [$setup['property']->code, 'date' => '2026-10-15', 'session' => $session]);
}

/**
 * The page's `session` prop, as the Sheet's partial reload asks for it.
 *
 * @param  array<string, mixed>  $setup
 * @return array<string, mixed>|null
 */
function activitySessionProp(array $setup, string $session): ?array
{
    return test()->get(activitySessionUrl($setup, $session), [
        'X-Inertia' => 'true',
        'X-Inertia-Partial-Component' => 'activities/index',
        'X-Inertia-Partial-Data' => 'session',
        'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()) ?? '',
    ])->assertOk()->json('props.session');
}

test('the Session Sheet lists the live bookings of one session, with the places from rooms and from events', function () {
    $setup = activitySessionSetup();
    $guest = facilityReportBooking($setup, $setup['walk'], false, ['quantity' => 2, 'children' => 1, 'private' => true, 'notes' => 'Pick up at the jetty']);
    $setup['event']->update(['notes' => 'Group leader pays on arrival']);
    $group = facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 15, 'status' => FacilityBookingStatus::Tentative]);
    facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 5, 'status' => FacilityBookingStatus::Cancelled]);
    facilityReportBooking($setup, $setup['walk'], true, ['starts_at' => '18:00', 'ends_at' => '20:00']);
    facilityReportBooking($setup, $setup['walk'], false, ['booking_date' => '2026-10-14']);
    ReservationRemark::factory()->for($setup['reservation'])->create(['kind' => RemarkKind::Dietary, 'body' => 'No pork']);
    ReservationRemark::factory()->for($setup['reservation'])->create(['kind' => RemarkKind::Package, 'body' => 'TK01 - Sandakan Nature Tours']);
    ReservationRemark::factory()->for($setup['reservation'])->create(['kind' => RemarkKind::Payment, 'body' => 'Collect TTx']);
    $this->actingAs($setup['owner']);

    $session = activitySessionProp($setup, "{$setup['walk']->id}.2026-10-15.20:00-22:00");

    expect($session['slot'])->toMatchArray(['facility' => 'Night Walk', 'date' => '2026-10-15', 'startsAt' => '20:00', 'endsAt' => '22:00', 'booked' => 17])
        ->and($session['fromRooms'])->toBe(2)
        ->and($session['nonRoom'])->toBe(15)
        ->and(collect($session['rows'])->pluck('id')->all())->toBe([$guest->id, $group->id])
        ->and($session['rows'][0])->toMatchArray([
            'bookingNumber' => $setup['reservation']->reference,
            'rooms' => '12',
            'adults' => 1,
            'children' => 1,
            'stayFrom' => '2026-10-14',
            'stayTo' => '2026-10-16',
            'inHouse' => false,
            'private' => true,
            'notes' => 'Pick up at the jetty',
            'eventNotes' => null,
            'dietary' => 'No pork',
            'package' => 'TK01 - Sandakan Nature Tours',
            'reservationId' => $setup['reservation']->id,
            'eventId' => null,
        ])
        ->and($session['rows'][0])->not->toHaveKeys(['amount', 'folio'])
        ->and($session['rows'][1])->toMatchArray([
            'owner' => 'Borneo Trails group',
            'bookingNumber' => $setup['event']->number,
            'rooms' => null,
            'adults' => 15,
            'children' => 0,
            'stayFrom' => '2026-10-15',
            'stayTo' => '2026-10-15',
            'eventNotes' => 'Group leader pays on arrival',
            'dietary' => null,
            'package' => null,
            'reservationId' => null,
            'eventId' => $setup['event']->id,
        ]);
});

test('an empty session opens with no rows, and the page sends no session without the key', function () {
    $setup = activitySessionSetup();
    $this->actingAs($setup['owner']);

    expect(activitySessionProp($setup, "{$setup['walk']->id}.2026-10-15.20:00-22:00"))->toMatchArray(['fromRooms' => 0, 'nonRoom' => 0, 'rows' => []]);

    $this->get(route('activities.index', [$setup['property']->code, 'date' => '2026-10-15']))
        ->assertInertia(fn (Assert $page) => $page->where('session', null)->where('sessionKey', null));
});

test('a key that does not parse, a time that is no slot, a facility or another property\'s activity gives no session', function () {
    $setup = activitySessionSetup();
    $other = activitySessionSetup();
    $onsen = Facility::factory()->byPerson()->facility()->create(['property_id' => $setup['property']->id, 'name' => 'Public onsen']);
    FacilitySession::factory()->for($onsen)->create(['starts_at' => '20:00', 'ends_at' => '22:00']);
    $this->actingAs($setup['owner']);

    foreach ([
        'nonsense',
        "{$setup['walk']->id}.2026-02-31.20:00-22:00",
        "{$setup['walk']->id}.2026-10-15.09:00-10:00",
        "{$onsen->id}.2026-10-15.20:00-22:00",
        "{$other['walk']->id}.2026-10-15.20:00-22:00",
    ] as $key) {
        expect(activitySessionProp($setup, $key))->toBeNull();
    }
});

test('the Session Sheet needs reservations.view or events.view on top of front-desk.view, and the buttons need more', function () {
    $setup = activitySessionSetup();
    facilityReportBooking($setup, $setup['walk'], false);
    $key = "{$setup['walk']->id}.2026-10-15.20:00-22:00";

    $this->actingAs(User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView, PermissionEnum::EventsView])->create());
    expect(activitySessionProp($setup, $key)['rows'])->toHaveCount(1);
    $this->get(activitySessionUrl($setup, $key))
        ->assertInertia(fn (Assert $page) => $page->where('canViewSessionGuests', true)->where('canAssign', false)->where('canViewList', false)->where('canViewReservations', false));

    $this->actingAs(User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView])->create());
    expect(activitySessionProp($setup, $key))->toBeNull();
    $this->get(activitySessionUrl($setup, $key))
        ->assertInertia(fn (Assert $page) => $page->where('canViewSessionGuests', false)->has('slots'));

    $this->actingAs(User::factory()->for($setup['property'])->withPermissions([PermissionEnum::GuestsView])->create())
        ->get(activitySessionUrl($setup, $key))
        ->assertForbidden();
});

test('the Session Sheet costs the same number of queries however many bookings it lists', function () {
    $setup = activitySessionSetup();
    $this->actingAs($setup['owner']);
    $key = "{$setup['walk']->id}.2026-10-15.20:00-22:00";
    $count = function () use ($setup, $key): int {
        Model::preventLazyLoading();
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            activitySessionProp($setup, $key);

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            Model::preventLazyLoading(false);
        }
    };
    facilityReportBooking($setup, $setup['walk'], false);
    facilityReportBooking($setup, $setup['walk'], true);
    $count();
    $few = $count();

    foreach (range(1, 4) as $index) {
        facilityReportBooking($setup, $setup['walk'], $index % 2 === 0, ['quantity' => 1]);
    }

    expect($count())->toBe($few);
});

test('Print gives the session as a PDF, with reports.view, and a key that is no session is a 404', function () {
    $setup = activitySessionSetup();
    facilityReportBooking($setup, $setup['walk'], false);
    $url = fn (string $key): string => route('activities.session-pdf', [$setup['property']->code, 'session' => $key]);
    $key = "{$setup['walk']->id}.2026-10-15.20:00-22:00";

    $this->actingAs($setup['owner'])->get($url($key))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $this->get($url("{$setup['walk']->id}.2026-10-15.09:00-10:00"))->assertNotFound();
    $this->get(route('activities.session-pdf', $setup['property']->code))->assertSessionHasErrors('session');

    $this->actingAs(User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView])->create())
        ->get($url($key))
        ->assertForbidden();
    $this->actingAs(User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView, PermissionEnum::ReportsView])->create())
        ->get($url($key))
        ->assertForbidden();
    $this->actingAs(User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView, PermissionEnum::ReportsView, PermissionEnum::ReservationsView])->create())
        ->get($url($key))
        ->assertOk();
});

test('the printed session has the Sheet columns, the crew, the sentence and the pax totals', function () {
    $setup = activitySessionSetup();
    facilityReportBooking($setup, $setup['walk'], false, ['quantity' => 3, 'children' => 1, 'notes' => 'Pick up at the jetty']);
    facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 2]);
    $sessionBookings = app(ActivitySessionBookings::class);
    $session = $sessionBookings->forKey($setup['property'], "{$setup['walk']->id}.2026-10-15.20:00-22:00");

    $heading = $sessionBookings->printHeading($setup['property'], $session);
    $html = view('pdf.activity-session', [...$heading, 'session' => $session])->render();

    expect($heading['description'])->toBe('5 of '.$setup['walk']->capacity.' people booked, 3 from rooms and 2 non-room.')
        ->and($html)->not->toContain('Party')
        ->and($html)->toContain('Booking', 'Type', 'Pax', 'Stay', 'Remarks', 'Room 12', 'Non-room', 'A2 C1', 'A4 C1', 'Pick up at the jetty', '14 – 16 Oct');
});
