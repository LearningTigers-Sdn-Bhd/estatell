<?php

use App\Data\Reports\ReportFilters;
use App\Enums\FacilityBookedBy;
use App\Enums\FacilityBookingStatus;
use App\Enums\PermissionEnum;
use App\Enums\ReportKey;
use App\Features\Facilities;
use App\Models\Event;
use App\Models\Facility;
use App\Models\FacilityBoat;
use App\Models\FacilityBooking;
use App\Models\FacilityGuide;
use App\Models\FacilitySession;
use App\Models\FacilitySlotCrew;
use App\Models\Property;
use App\Models\User;
use App\Navigation\FrontDeskNavigation;
use App\Services\Facilities\ActivityRunSheet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/EventSetup.php';

/**
 * The event setup with the River Safari (by person, 12 places, sessions 06:00–08:00 and 16:00–18:00) and the Night
 * Walk (by person, 20 places, no sessions), an event on 15 Oct 2026, a guide and a 10-seat boat.
 *
 * @return array{property: Property, owner: User, safari: Facility, walk: Facility, event: Event, guide: FacilityGuide, boat: FacilityBoat}
 */
function activityCrewSetup(): array
{
    ['property' => $property, 'owner' => $owner] = eventSetup();
    [$event] = makeEvent($property, $owner, ['name' => 'Borneo Trails group', 'starts_on' => '2026-10-15', 'ends_on' => '2026-10-15']);
    $safari = Facility::factory()->create(['property_id' => $property->id, 'name' => 'River Safari', 'booked_by' => FacilityBookedBy::Person, 'capacity' => 12, 'position' => 1]);
    FacilitySession::factory()->for($safari)->create(['starts_at' => '16:00', 'ends_at' => '18:00']);
    FacilitySession::factory()->for($safari)->create(['starts_at' => '06:00', 'ends_at' => '08:00']);
    $walk = Facility::factory()->create(['property_id' => $property->id, 'name' => 'Night Walk', 'booked_by' => FacilityBookedBy::Person, 'capacity' => 20, 'position' => 2]);

    return [
        'property' => $property,
        'owner' => $owner,
        'safari' => $safari,
        'walk' => $walk,
        'event' => $event,
        'guide' => FacilityGuide::factory()->for($property)->create(['name' => 'Jamil', 'phone' => '+60111222333']),
        'boat' => FacilityBoat::factory()->for($property)->create(['name' => 'Kingfisher', 'seats' => 10]),
    ];
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $attributes
 */
function activityCrewBooking(array $setup, Facility $facility, array $attributes = []): FacilityBooking
{
    return FacilityBooking::factory()->create(['event_id' => $setup['event']->id, 'facility_id' => $facility->id, 'booking_date' => '2026-10-15', ...$attributes]);
}

/** @param  array<string, mixed>  $setup */
function activityCrewAssign(array $setup, Facility $facility, string $starts, string $ends, ?int $guideId, ?int $boatId, string $date = '2026-10-15'): string
{
    return route('activities.assign', [$setup['property']->code, $facility->id]).'?'.http_build_query(array_filter([
        'date' => $date, 'starts_at' => $starts, 'ends_at' => $ends,
    ])).($guideId === null ? '' : "&facility_guide_id={$guideId}").($boatId === null ? '' : "&facility_boat_id={$boatId}");
}

test('guides and boats are added and edited on the Facilities settings tabs, with unique names per property', function () {
    $setup = activityCrewSetup();
    $other = activityCrewSetup();
    $code = $setup['property']->code;
    $this->actingAs($setup['owner']);

    $this->get(route('settings.activities.guides.index', $code))->assertInertia(fn (Assert $page) => $page
        ->component('settings/activities/guides')
        ->has('guides', 1)
        ->where('guides.0', ['id' => $setup['guide']->id, 'name' => 'Jamil', 'phone' => '+60111222333', 'active' => true, 'upcomingSessions' => 0]));

    $this->post(route('settings.activities.guides.store', $code), ['name' => ' Rosli ', 'phone' => ''])->assertSessionHasNoErrors();
    $this->post(route('settings.activities.guides.store', $code), ['name' => 'jamil'])->assertSessionHasErrors('name');
    $this->post(route('settings.activities.boats.store', $code), ['name' => 'Hornbill', 'seats' => '8'])->assertSessionHasNoErrors();
    $this->post(route('settings.activities.boats.store', $code), ['name' => 'Otter', 'seats' => '0'])->assertSessionHasErrors('seats');
    $this->put(route('settings.activities.boats.update', [$code, $setup['boat']->id]), ['name' => 'Kingfisher', 'seats' => '10', 'active' => false])->assertSessionHasNoErrors();
    $this->put(route('settings.activities.guides.update', [$code, $other['guide']->id]), ['name' => 'Stolen'])->assertNotFound();

    expect(FacilityGuide::query()->where('property_id', $setup['property']->id)->pluck('name')->sort()->values()->all())->toBe(['Jamil', 'Rosli'])
        ->and(FacilityBoat::query()->where('property_id', $setup['property']->id)->where('name', 'Hornbill')->value('seats'))->toBe(8)
        ->and($setup['boat']->fresh()->active)->toBeFalse()
        ->and(Activity::query()->where('event', 'facility_guide.created')->count())->toBe(1);

    $frontDesk = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView])->create();
    $this->actingAs($frontDesk)->get(route('settings.activities.boats.index', $code))->assertForbidden();
});

test('the run sheet lists every session of the activities and the other booked times, with the places booked', function () {
    $setup = activityCrewSetup();
    activityCrewBooking($setup, $setup['safari'], ['starts_at' => '06:00', 'ends_at' => '08:00', 'quantity' => 8]);
    activityCrewBooking($setup, $setup['safari'], ['starts_at' => '06:00', 'ends_at' => '08:00', 'quantity' => 3, 'status' => FacilityBookingStatus::Tentative]);
    activityCrewBooking($setup, $setup['safari'], ['starts_at' => '06:00', 'ends_at' => '08:00', 'quantity' => 5, 'status' => FacilityBookingStatus::Cancelled]);
    activityCrewBooking($setup, $setup['walk'], ['starts_at' => '20:00', 'ends_at' => '22:00', 'quantity' => 4]);
    activityCrewBooking($setup, $setup['safari'], ['starts_at' => '06:00', 'ends_at' => '08:00', 'booking_date' => '2026-10-16']);
    Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Riverside Hall', 'booked_by' => FacilityBookedBy::Item]);

    $this->actingAs($setup['owner'])->get(route('activities.index', [$setup['property']->code, 'date' => '2026-10-15']))->assertInertia(fn (Assert $page) => $page
        ->component('activities/index')
        ->where('canAssign', true)
        ->where('weekendDays', $setup['property']->settings->weekend_nights->isoWeekdays())
        ->has('guides', 1)
        ->has('boats', 1)
        ->where('slots', fn ($slots) => collect($slots)->where('date', '2026-10-15')->values()->map(fn ($slot) => [$slot['facility'], $slot['startsAt'], $slot['endsAt'], $slot['booked'], $slot['bookings'], $slot['isSession']])->all() === [
            ['River Safari', '06:00', '08:00', 11, 2, true],
            ['River Safari', '16:00', '18:00', 0, 0, true],
            ['Night Walk', '20:00', '22:00', 4, 1, false],
        ]));
});

test('staff pick the guide and boat of a session, and the participant list names them', function () {
    $setup = activityCrewSetup();
    activityCrewBooking($setup, $setup['safari'], ['starts_at' => '06:00', 'ends_at' => '08:00', 'quantity' => 11]);
    $this->actingAs($setup['owner']);

    $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', $setup['guide']->id, $setup['boat']->id))->assertSessionHasNoErrors();
    $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', $setup['guide']->id, $setup['boat']->id));

    $crew = FacilitySlotCrew::query()->sole();
    expect($crew->facility_guide_id)->toBe($setup['guide']->id)
        ->and($crew->property_id)->toBe($setup['property']->id)
        ->and(Activity::query()->where('event', 'facility.slot_crew_assigned')->count())->toBe(1);

    $this->get(route('activities.index', [$setup['property']->code, 'date' => '2026-10-15']))->assertInertia(fn (Assert $page) => $page
        ->where('slots', fn ($slots) => collect($slots)->firstWhere(fn ($slot) => $slot['date'] === '2026-10-15' && $slot['startsAt'] === '06:00')['guideId'] === $setup['guide']->id
            && collect($slots)->firstWhere(fn ($slot) => $slot['date'] === '2026-10-15' && $slot['startsAt'] === '06:00')['boatSeats'] === 10));

    $report = ReportKey::FacilityBookings->report();
    $filters = new ReportFilters('2026-10-15', '2026-10-15');
    expect($report->sections($report->rows($setup['property'], $filters), $filters)[0]->title)
        ->toBe('River Safari · 15 Oct · 06:00–08:00 · Guide: Jamil · Boat: Kingfisher');

    $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', null, null));
    expect(FacilitySlotCrew::query()->count())->toBe(0);

    $this->put(activityCrewAssign($setup, $setup['safari'], '16:00', '18:00', $setup['guide']->id, null))->assertSessionHasNoErrors();
    expect(FacilitySlotCrew::query()->sole()->starts_at)->toBe('16:00:00');
});

test('the pick is refused for an unavailable or another property\'s guide or boat, and for a time that is no slot', function () {
    $setup = activityCrewSetup();
    $other = activityCrewSetup();
    $setup['boat']->update(['active' => false]);
    $this->actingAs($setup['owner']);

    $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', $other['guide']->id, null))
        ->assertSessionHas('inertia.flash_data.toast.message', 'That guide is not available. Pick another.');
    $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', null, $setup['boat']->id))
        ->assertSessionHas('inertia.flash_data.toast.message', 'That boat is not available. Pick another.');
    $this->put(activityCrewAssign($setup, $setup['safari'], '09:00', '10:00', $setup['guide']->id, null))
        ->assertSessionHas('inertia.flash_data.toast.message', 'This session is no longer on the run sheet. Reload the page.');
    $this->put(activityCrewAssign($setup, $other['safari'], '06:00', '08:00', $setup['guide']->id, null))->assertNotFound();

    expect(FacilitySlotCrew::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'facility.slot_crew_assigned')->count())->toBe(0);
});

test('the run sheet needs front-desk.view, the pick needs facilities.book, and both need the Facilities feature', function () {
    $setup = activityCrewSetup();
    $viewer = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView])->create();
    $code = $setup['property']->code;

    $this->actingAs($viewer)->get(route('activities.index', [$code, 'date' => '2026-10-15']))->assertInertia(fn (Assert $page) => $page->where('canAssign', false));
    $this->actingAs($viewer)->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', $setup['guide']->id, null))->assertForbidden();
    $this->actingAs(User::factory()->for($setup['property'])->withPermissions([PermissionEnum::GuestsView])->create())->get(route('activities.index', $code))->assertForbidden();

    Feature::for($setup['property'])->deactivate(Facilities::class);
    $this->actingAs($setup['owner'])->get(route('activities.index', $code))->assertNotFound();
    $this->actingAs($setup['owner'])->get(route('settings.activities.guides.index', $code))->assertNotFound();
});

test('the run sheet costs the same number of queries however many activities and sessions it lists', function () {
    $setup = activityCrewSetup();
    $this->actingAs($setup['owner'])->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', $setup['guide']->id, $setup['boat']->id));
    $count = function () use ($setup): int {
        Model::preventLazyLoading();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($setup['owner'])->get(route('activities.index', [$setup['property']->code, 'date' => '2026-10-15']))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        Model::preventLazyLoading(false);

        return $queries;
    };
    $count();
    $few = $count();

    foreach (range(1, 4) as $index) {
        $facility = Facility::factory()->create(['property_id' => $setup['property']->id, 'booked_by' => FacilityBookedBy::Person, 'capacity' => 10]);
        FacilitySession::factory()->for($facility)->create(['starts_at' => '09:00', 'ends_at' => '10:00']);
        activityCrewBooking($setup, $facility, ['starts_at' => '09:00', 'ends_at' => '10:00']);
        (new FacilitySlotCrew(['facility_id' => $facility->id, 'slot_date' => '2026-10-15', 'starts_at' => '09:00:00', 'ends_at' => '10:00:00', 'facility_boat_id' => $setup['boat']->id]))->forceFill(['property_id' => $setup['property']->id])->save();
    }

    expect($count())->toBe($few);
});

test('the Guides and Boats settings moved from Facilities to Activities', function () {
    expect(Route::has('settings.activities.guides.index'))->toBeTrue()
        ->and(Route::has('settings.activities.boats.index'))->toBeTrue()
        ->and(Route::has('settings.facilities.guides.index'))->toBeFalse()
        ->and(Route::has('settings.facilities.boats.index'))->toBeFalse();
});

test('the run sheet lists activities by kind, with their crew needs, and leaves out facilities booked by person', function () {
    $setup = activityCrewSetup();
    $setup['safari']->update(['needs_guide' => true, 'needs_boat' => true]);
    $charter = Facility::factory()->activity()->create(['property_id' => $setup['property']->id, 'name' => 'Private boat', 'capacity' => 3, 'position' => 3]);
    FacilitySession::factory()->for($charter)->create(['starts_at' => '10:00', 'ends_at' => '11:00']);
    $onsen = Facility::factory()->byPerson()->facility()->create(['property_id' => $setup['property']->id, 'name' => 'Public onsen', 'position' => 4]);
    FacilitySession::factory()->for($onsen)->create(['starts_at' => '17:00', 'ends_at' => '18:00']);

    $this->actingAs($setup['owner'])->get(route('activities.index', [$setup['property']->code, 'date' => '2026-10-15']))->assertInertia(fn (Assert $page) => $page
        ->where('slots', fn ($slots) => collect($slots)->where('date', '2026-10-15')->values()->map(fn ($slot) => [$slot['facility'], $slot['date'], $slot['startsAt'], $slot['unit'], $slot['needsGuide'], $slot['needsBoat']])->all() === [
            ['River Safari', '2026-10-15', '06:00', 'people', true, true],
            ['River Safari', '2026-10-15', '16:00', 'people', true, true],
            ['Private boat', '2026-10-15', '10:00', 'items', false, false],
        ]));
});

test('the run sheet covers a range of dates, by date, in the same number of queries as one date', function () {
    $setup = activityCrewSetup();
    activityCrewBooking($setup, $setup['walk'], ['starts_at' => '20:00', 'ends_at' => '22:00', 'quantity' => 4, 'booking_date' => '2026-10-16']);
    (new FacilitySlotCrew(['facility_id' => $setup['safari']->id, 'slot_date' => '2026-10-15', 'starts_at' => '16:00:00', 'ends_at' => '18:00:00', 'facility_guide_id' => $setup['guide']->id, 'facility_boat_id' => $setup['boat']->id]))
        ->forceFill(['property_id' => $setup['property']->id])->save();
    (new FacilitySlotCrew(['facility_id' => $setup['safari']->id, 'slot_date' => '2026-10-16', 'starts_at' => '06:00:00', 'ends_at' => '08:00:00', 'facility_guide_id' => $setup['guide']->id]))
        ->forceFill(['property_id' => $setup['property']->id])->save();
    $runSheet = app(ActivityRunSheet::class);
    $queries = function (callable $run): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $run();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $slots = $runSheet->slots($setup['property'], CarbonImmutable::parse('2026-10-15'), CarbonImmutable::parse('2026-10-16'));

    expect(collect($slots)->map(fn ($slot) => [$slot->date, $slot->facility, $slot->startsAt, $slot->booked, $slot->guideId])->all())->toBe([
        ['2026-10-15', 'River Safari', '06:00', 0, null],
        ['2026-10-15', 'River Safari', '16:00', 0, $setup['guide']->id],
        ['2026-10-16', 'River Safari', '06:00', 0, $setup['guide']->id],
        ['2026-10-16', 'River Safari', '16:00', 0, null],
        ['2026-10-16', 'Night Walk', '20:00', 4, null],
    ])->and($queries(fn () => $runSheet->slots($setup['property'], CarbonImmutable::parse('2026-10-15'), CarbonImmutable::parse('2026-10-21'))))
        ->toBe($queries(fn () => $runSheet->slots($setup['property'], CarbonImmutable::parse('2026-10-15'))));
});

test('a facility gets no guide or boat, even at a booked time', function () {
    $setup = activityCrewSetup();
    $onsen = Facility::factory()->byPerson()->facility()->create(['property_id' => $setup['property']->id, 'name' => 'Public onsen']);
    FacilitySession::factory()->for($onsen)->create(['starts_at' => '17:00', 'ends_at' => '18:00']);
    activityCrewBooking($setup, $onsen, ['starts_at' => '17:00', 'ends_at' => '18:00']);

    $this->actingAs($setup['owner'])->put(activityCrewAssign($setup, $onsen, '17:00', '18:00', $setup['guide']->id, null))
        ->assertSessionHas('inertia.flash_data.toast.message', 'This session is no longer on the run sheet. Reload the page.');

    expect(FacilitySlotCrew::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'facility.slot_crew_assigned')->count())->toBe(0);
});

test('the Activity Calendar nav item sits in Overview after Room View, only when the property has an activity', function () {
    $setup = activityCrewSetup();
    setPermissionsTeamId($setup['property']->id);
    $groups = fn () => collect(app(FrontDeskNavigation::class)->groups($setup['property']->fresh(), $setup['owner']))
        ->mapWithKeys(fn ($group) => [$group->label => collect($group->items)->pluck('title')->all()]);

    expect($groups()['Overview'])->toBe(['Dashboard', 'Timeline View', 'Room View', 'Activity Calendar'])
        ->and($groups()['Rooms'])->not->toContain('Activities');

    $setup['safari']->update(['active' => false]);
    $setup['walk']->update(['kind' => 'facility']);
    expect($groups()['Overview'])->toContain('Activity Calendar');

    $setup['safari']->update(['kind' => 'facility']);
    expect($groups()['Overview'])->not->toContain('Activity Calendar');
});

test('the calendar loads the Monday to Sunday week that holds the date, in Week or Day view', function () {
    $setup = activityCrewSetup();
    activityCrewBooking($setup, $setup['walk'], ['starts_at' => '20:00', 'ends_at' => '22:00', 'booking_date' => '2026-10-18']);
    activityCrewBooking($setup, $setup['walk'], ['starts_at' => '20:00', 'ends_at' => '22:00', 'booking_date' => '2026-10-19']);
    $this->actingAs($setup['owner']);

    $this->get(route('activities.index', [$setup['property']->code, 'date' => '2026-10-15']))->assertInertia(fn (Assert $page) => $page
        ->component('activities/index')
        ->where('view', 'week')
        ->where('from', '2026-10-12')
        ->where('to', '2026-10-18')
        ->where('slots', fn ($slots) => collect($slots)->pluck('date')->unique()->values()->all() === ['2026-10-12', '2026-10-13', '2026-10-14', '2026-10-15', '2026-10-16', '2026-10-17', '2026-10-18']
            && collect($slots)->where('facility', 'Night Walk')->pluck('date')->all() === ['2026-10-18']));

    $this->get(route('activities.index', [$setup['property']->code, 'date' => '2026-10-18', 'view' => 'day']))->assertInertia(fn (Assert $page) => $page
        ->where('view', 'day')
        ->where('date', '2026-10-18')
        ->where('from', '2026-10-12'));

    $this->get(route('activities.index', [$setup['property']->code, 'view' => 'month']))->assertSessionHasErrors('view');
});

test('the calendar lists every activity for its picker, in settings order, with availability and sessions, without facilities', function () {
    $setup = activityCrewSetup();
    $setup['walk']->update(['active' => false]);
    Facility::factory()->facility()->create(['property_id' => $setup['property']->id, 'name' => 'Riverside Hall', 'position' => 3]);
    Facility::factory()->activity()->create(['name' => 'Other property tour']);

    $this->actingAs($setup['owner'])->get(route('activities.index', $setup['property']->code))->assertInertia(fn (Assert $page) => $page
        ->where('activities', fn ($activities) => collect($activities)->map(fn ($activity) => [
            $activity['id'], $activity['name'], $activity['available'], collect($activity['sessions'])->map(fn ($session) => $session['startsAt'].'–'.$session['endsAt'])->all(),
        ])->all() === [
            [$setup['safari']->id, 'River Safari', true, ['06:00–08:00', '16:00–18:00']],
            [$setup['walk']->id, 'Night Walk', false, []],
        ]));
});

/**
 * @param  array<string, mixed>  $setup
 */
function activityCrewSlot(array $setup, string $date, ?FacilityGuide $guide, ?FacilityBoat $boat): FacilitySlotCrew
{
    $slot = new FacilitySlotCrew(['facility_id' => $setup['safari']->id, 'slot_date' => $date, 'starts_at' => '06:00', 'ends_at' => '08:00', 'facility_guide_id' => $guide?->id, 'facility_boat_id' => $boat?->id]);
    $slot->property_id = $setup['property']->id;
    $slot->save();

    return $slot;
}

test('a guide or boat picked only for past sessions is deleted; the sessions keep it and the name is free again', function () {
    $setup = activityCrewSetup();
    $slot = activityCrewSlot($setup, '2026-10-10', $setup['guide'], $setup['boat']);
    $code = $setup['property']->code;

    $this->actingAs($setup['owner'])
        ->delete(route('settings.activities.guides.destroy', [$code, $setup['guide']]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Jamil deleted.']);
    $this->delete(route('settings.activities.boats.destroy', [$code, $setup['boat']]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kingfisher deleted.']);

    $slot->refresh();
    expect(FacilityGuide::query()->count())->toBe(0)
        ->and(FacilityBoat::query()->count())->toBe(0)
        ->and($slot->guide->name)->toBe('Jamil')
        ->and($slot->guide->active)->toBeFalse()
        ->and($slot->boat->name)->toBe('Kingfisher')
        ->and(Activity::query()->whereIn('event', ['facility_guide.deleted', 'facility_boat.deleted'])->count())->toBe(2);

    $this->get(route('settings.activities.guides.index', $code))->assertInertia(fn (Assert $page) => $page->has('guides', 0));
    $this->post(route('settings.activities.guides.store', $code), ['name' => 'Jamil'])->assertSessionHasNoErrors();
});

test('a guide or boat picked for a session from the business date on cannot be deleted, and the page counts the sessions', function () {
    $setup = activityCrewSetup();
    activityCrewSlot($setup, '2026-10-14', $setup['guide'], $setup['boat']);
    $code = $setup['property']->code;

    $this->actingAs($setup['owner'])
        ->delete(route('settings.activities.guides.destroy', [$code, $setup['guide']]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Jamil is picked for upcoming sessions. Pick someone else first, or turn them off.']);
    $this->delete(route('settings.activities.boats.destroy', [$code, $setup['boat']]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Kingfisher is picked for upcoming sessions. Pick another boat first, or turn it off.']);

    expect(FacilityGuide::query()->count())->toBe(1)->and(FacilityBoat::query()->count())->toBe(1);

    $this->get(route('settings.activities.guides.index', $code))->assertInertia(fn (Assert $page) => $page->where('guides.0.upcomingSessions', 1));
    $this->get(route('settings.activities.boats.index', $code))->assertInertia(fn (Assert $page) => $page->where('boats.0.upcomingSessions', 1));
});

test('deleting a guide or boat needs settings.manage and stays inside the property', function () {
    $setup = activityCrewSetup();
    $other = activityCrewSetup();
    $frontDesk = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView])->create();
    $code = $setup['property']->code;

    $this->actingAs($frontDesk)->delete(route('settings.activities.guides.destroy', [$code, $setup['guide']]))->assertForbidden();
    $this->actingAs($setup['owner'])->delete(route('settings.activities.guides.destroy', [$code, $other['guide']]))->assertNotFound();
    $this->delete(route('settings.activities.boats.destroy', [$code, $other['boat']]))->assertNotFound();

    expect(FacilityGuide::query()->count())->toBe(2)->and(FacilityBoat::query()->count())->toBe(2);
});

test('a session gets a boatman from the Guides list beside its guide, named on the calendar and the participant list', function () {
    $setup = activityCrewSetup();
    $boatman = FacilityGuide::factory()->for($setup['property'])->create(['name' => 'Rosli']);
    activityCrewBooking($setup, $setup['safari'], ['starts_at' => '06:00', 'ends_at' => '08:00', 'quantity' => 4]);
    $this->actingAs($setup['owner']);

    $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', $setup['guide']->id, $setup['boat']->id)."&facility_boatman_id={$boatman->id}")->assertSessionHasNoErrors();

    expect(FacilitySlotCrew::query()->sole()->facility_boatman_id)->toBe($boatman->id)
        ->and(Activity::query()->where('event', 'facility.slot_crew_assigned')->sole()->properties['facility_boatman_id'])->toBe($boatman->id);

    $this->get(route('activities.index', [$setup['property']->code, 'date' => '2026-10-15']))->assertInertia(fn (Assert $page) => $page
        ->where('slots', fn ($slots) => collect($slots)->firstWhere(fn ($slot) => $slot['date'] === '2026-10-15' && $slot['startsAt'] === '06:00')['boatmanId'] === $boatman->id));

    $report = ReportKey::FacilityBookings->report();
    $filters = new ReportFilters('2026-10-15', '2026-10-15');
    expect($report->sections($report->rows($setup['property'], $filters), $filters)[0]->title)
        ->toBe('River Safari · 15 Oct · 06:00–08:00 · Guide: Jamil · Boatman: Rosli · Boat: Kingfisher');

    // A boatman alone keeps the row; clearing all three removes it.
    $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', null, null)."&facility_boatman_id={$boatman->id}");
    expect(FacilitySlotCrew::query()->sole()->only(['facility_guide_id', 'facility_boatman_id', 'facility_boat_id']))
        ->toBe(['facility_guide_id' => null, 'facility_boatman_id' => $boatman->id, 'facility_boat_id' => null]);

    $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', null, null));
    expect(FacilitySlotCrew::query()->count())->toBe(0);
});

test('a boatman who is off or of another property is refused, and a boatman of an upcoming session cannot be deleted', function () {
    $setup = activityCrewSetup();
    $other = activityCrewSetup();
    $off = FacilityGuide::factory()->for($setup['property'])->create(['name' => 'Off', 'active' => false]);
    $this->actingAs($setup['owner']);

    foreach ([$off, $other['guide']] as $boatman) {
        $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', null, null)."&facility_boatman_id={$boatman->id}")
            ->assertSessionHas('inertia.flash_data.toast.message', 'That boatman is not available. Pick another.');
    }
    expect(FacilitySlotCrew::query()->count())->toBe(0);

    $this->put(activityCrewAssign($setup, $setup['safari'], '06:00', '08:00', null, null, '2026-10-14')."&facility_boatman_id={$setup['guide']->id}")->assertSessionHasNoErrors();

    $this->delete(route('settings.activities.guides.destroy', [$setup['property']->code, $setup['guide']]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Jamil is picked for upcoming sessions. Pick someone else first, or turn them off.']);
    $this->get(route('settings.activities.guides.index', $setup['property']->code))->assertInertia(fn (Assert $page) => $page->where('guides.0.upcomingSessions', 1));
});
