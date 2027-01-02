<?php

use App\Actions\Rates\SendMarketDateReminders;
use App\Actions\Rates\SyncHolidayCalendars;
use App\Enums\HolidaySource;
use App\Enums\PermissionEnum;
use App\Enums\PropertyStatus;
use App\Events\RatesChanged;
use App\Features\MarketCalendar as MarketCalendarFeature;
use App\Models\DynamicRateSetting;
use App\Models\MarketCalendar;
use App\Models\MarketDate;
use App\Models\MarketDateReminder;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\User;
use App\Notifications\LocalEventComing;
use App\Services\Rates\HolidayFeedFailed;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

const ALL_STATE_CODES = ['JHR', 'KDH', 'KTN', 'MLK', 'NSN', 'PHG', 'PRK', 'PLS', 'PNG', 'SBH', 'SWK', 'SGR', 'TRG', 'KUL', 'LBN', 'PJY'];

/**
 * Answer the feed: rows by "path year", an empty list for anything else.
 *
 * @param  array<string, mixed>  $answers
 */
function fakeHolidayFeed(array $answers): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(function ($request) use ($answers) {
        $key = basename((string) parse_url($request->url(), PHP_URL_PATH)).' '.$request['year'];
        $answer = $answers[$key] ?? [];

        return is_int($answer) ? Http::response(['error' => []], $answer) : Http::response(['data' => $answer]);
    });
}

/** @return array<string, mixed> */
function publicHoliday(string $name, string $date, array $states = ALL_STATE_CODES, bool $mayChange = false): array
{
    return ['name' => $name, 'date' => $date, 'day_name' => 'Monday', 'is_subject_to_change' => $mayChange, 'state_codes' => $states];
}

function feedCalendar(HolidaySource $source): MarketCalendar
{
    return MarketCalendar::query()->where('source', $source)->firstOrFail();
}

/** A live property in a state, with one person who manages its rates. */
function hotelIn(?string $state, PropertyStatus $status = PropertyStatus::Live): User
{
    $property = Property::factory()->create(['state_code' => $state, 'country_code' => 'MY', 'status' => $status]);
    Feature::for($property)->activate(MarketCalendarFeature::class);

    return User::factory()->for($property)->withPermissions([PermissionEnum::RatesManage, PermissionEnum::RatesView])->create();
}

function localEvent(array $attributes = [], string ...$states): MarketDate
{
    return MarketDate::factory()->for(MarketCalendar::query()->where('name', 'Local events')->firstOrFail(), 'calendar')
        ->inStates(...$states)->create($attributes);
}

test('the sync saves public and school holidays with their states', function () {
    fakeHolidayFeed([
        'holidays 2026' => [publicHoliday('Hari Krismas', '2026-12-25'), publicHoliday('Christmas Eve', '2026-12-24', ['SBH'], true)],
        'school-holidays 2027' => [['name' => 'Cuti Penggal 1', 'type' => 'term_break', 'group' => 'A', 'start_date' => '2027-03-05', 'end_date' => '2027-03-13', 'state_codes' => ['KTN', 'KDH']]],
    ]);

    expect(app(SyncHolidayCalendars::class)())->toBe(2);

    $public = feedCalendar(HolidaySource::MalaysiaPublicHolidays);
    $eve = $public->dates()->where('name', 'Christmas Eve')->firstOrFail();
    $school = feedCalendar(HolidaySource::MalaysiaSchoolHolidays)->dates()->sole();

    expect($public->synced_at)->not->toBeNull()
        ->and($public->dates()->where('name', 'Hari Krismas')->sole()->states)->toBeEmpty()
        ->and($eve->states->pluck('state')->all())->toBe(['Sabah'])
        ->and($eve->may_change)->toBeTrue()
        ->and($school->ends_on->toDateString())->toBe('2027-03-13')
        ->and($school->states->pluck('state')->all())->toBe(['Kedah', 'Kelantan']);
});

test('a second sync keeps unchanged dates, moves changed ones and drops the rest', function () {
    fakeHolidayFeed(['holidays 2026' => [
        publicHoliday('Hari Malaysia', '2026-09-16'),
        publicHoliday('Hari Deepavali', '2026-11-08', ['SBH'], true),
        publicHoliday('Cancelled', '2026-10-01'),
    ]]);
    app(SyncHolidayCalendars::class)();
    $kept = MarketDate::query()->where('name', 'Hari Malaysia')->sole()->id;

    fakeHolidayFeed(['holidays 2026' => [
        publicHoliday('Hari Malaysia', '2026-09-16'),
        publicHoliday('Hari Deepavali', '2026-11-09', ['SBH']),
    ]]);
    app(SyncHolidayCalendars::class)();

    expect(MarketDate::query()->orderBy('starts_on')->get()->map(fn (MarketDate $date) => $date->name.' '.$date->starts_on->toDateString())->all())
        ->toBe(['Hari Malaysia 2026-09-16', 'Hari Deepavali 2026-11-09'])
        ->and(MarketDate::query()->where('name', 'Hari Malaysia')->sole()->id)->toBe($kept);
});

test('a moved holiday keeps the percent a hotel set on it, and the channels hear about it', function () {
    fakeHolidayFeed(['holidays 2026' => [publicHoliday('Hari Raya', '2026-11-08', ['SBH'], true), publicHoliday('Hari Raya', '2026-11-09', ['JHR'], true)]]);
    app(SyncHolidayCalendars::class)();
    $settings = DynamicRateSetting::factory()->create();
    $percents = ['Sabah' => '40.00', 'Johor' => '25.00'];
    foreach ($percents as $state => $percent) {
        $settings->holidays()->create(['market_date_id' => MarketDate::query()->whereRelation('states', 'state', $state)->sole()->id, 'percent' => $percent]);
    }
    Event::fake([RatesChanged::class]);

    app(SyncHolidayCalendars::class)();
    Event::assertNotDispatched(RatesChanged::class);

    fakeHolidayFeed(['holidays 2026' => [publicHoliday('Hari Raya', '2026-11-10', ['JHR']), publicHoliday('Hari Raya', '2026-11-12', ['SBH'])]]);
    app(SyncHolidayCalendars::class)();

    foreach ($percents as $state => $percent) {
        expect($settings->holidays()->where('market_date_id', MarketDate::query()->whereRelation('states', 'state', $state)->sole()->id)->value('percent'))->toBe($percent);
    }
    Event::assertDispatched(RatesChanged::class, fn (RatesChanged $event): bool => $event->propertyId === $settings->property_id);
});

test('an answer without most of the saved dates is refused and reported', function () {
    Exceptions::fake();
    $holidays = array_map(fn (int $day): array => publicHoliday("Holiday {$day}", "2026-12-0{$day}"), range(1, 5));
    fakeHolidayFeed(['holidays 2026' => $holidays]);
    app(SyncHolidayCalendars::class)();

    fakeHolidayFeed(['holidays 2026' => array_slice($holidays, 0, 2)]);
    expect(app(SyncHolidayCalendars::class)())->toBe(0)->and(MarketDate::query()->count())->toBe(5);
    Exceptions::assertReported(HolidayFeedFailed::class);

    fakeHolidayFeed(['holidays 2026' => array_slice($holidays, 0, 3)]);
    expect(app(SyncHolidayCalendars::class)())->toBe(1)->and(MarketDate::query()->count())->toBe(3);
});

test('an empty, failed or malformed answer keeps the saved dates', function (mixed $answer) {
    fakeHolidayFeed(['holidays 2026' => [publicHoliday('Hari Krismas', '2026-12-25')]]);
    app(SyncHolidayCalendars::class)();

    fakeHolidayFeed(['holidays 2026' => $answer]);

    expect(app(SyncHolidayCalendars::class)())->toBe(0)
        ->and(MarketDate::query()->sole()->name)->toBe('Hari Krismas');
})->with([
    'empty' => [[]],
    'server error' => [500],
    'unknown state' => [[['name' => 'New', 'date' => '2026-12-26', 'state_codes' => ['XXX']]]],
    'bad date' => [[['name' => 'New', 'date' => 'soon', 'state_codes' => ['SBH']]]],
]);

test('the rate calendar shows the dates of the property state and those without a state', function () {
    $user = hotelIn('Sabah');
    PropertySetting::factory()->for($user->property)->create();
    localEvent(['name' => 'UMS Convocation', 'city' => 'Kota Kinabalu'], 'Sabah');
    localEvent(['name' => 'BTS Concert'], 'Kuala Lumpur');
    localEvent(['name' => 'Everywhere']);
    localEvent(['name' => 'Started before', 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-20'], 'Sabah', 'Johor');
    localEvent(['name' => 'Too late', 'starts_on' => '2026-12-12'], 'Sabah');

    $this->actingAs($user)
        ->get(route('rates.calendar', [$user->property->code, 'from' => '2026-11-20', 'to' => '2026-11-30']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('calendar.marketDates', 3)
            ->where('calendar.marketDates.0.name', 'Started before')
            ->where('calendar.marketDates.1.name', 'Everywhere')
            ->where('calendar.marketDates.2.name', 'UMS Convocation')
            ->where('calendar.marketDates.2.city', 'Kota Kinabalu'));
});

test('a property outside Malaysia does not see the Malaysian feeds', function () {
    $property = Property::factory()->create(['country_code' => 'SG', 'state_code' => null]);
    MarketDate::factory()->for(feedCalendar(HolidaySource::MalaysiaPublicHolidays), 'calendar')->create();
    $event = localEvent();

    expect(MarketDate::query()->forProperty($property)->pluck('id')->all())->toBe([$event->id]);
});

test('live hotels in the state are reminded once at 60 and once at 14 days', function () {
    Notification::fake();
    $sabah = hotelIn('Sabah');
    $viewer = User::factory()->for($sabah->property)->withPermissions([PermissionEnum::RatesView])->create();
    $johor = hotelIn('Johor');
    $noState = hotelIn(null);
    $onboarding = hotelIn('Sabah', PropertyStatus::Onboarding);
    localEvent(['name' => 'UMS Convocation', 'city' => 'Kota Kinabalu', 'starts_on' => '2026-12-13'], 'Sabah');
    $send = app(SendMarketDateReminders::class);

    // 14 October is 60 days before.
    $this->travelTo('2026-10-13 12:00:00');
    expect($send())->toBe(0);
    $this->travelTo('2026-10-14 12:00:00');
    expect($send())->toBe(1)->and($send())->toBe(0);
    $this->travelTo('2026-11-28 12:00:00');
    expect($send())->toBe(0);
    $this->travelTo('2026-11-29 12:00:00');
    expect($send())->toBe(1)->and($send())->toBe(0);

    Notification::assertSentToTimes($sabah, LocalEventComing::class, 2);
    Notification::assertNotSentTo([$viewer, $johor, $noState, $onboarding], LocalEventComing::class);
    Notification::assertSentTo($sabah, fn (LocalEventComing $notification): bool => $notification->toArray($sabah)['body'] === 'UMS Convocation, Kota Kinabalu, 13 Dec 2026. Demand may rise, so check your rates.');
});

test('an event added late gets one reminder, and a calendar with reminders off gets none', function () {
    Notification::fake();
    $user = hotelIn('Sabah');
    localEvent(['starts_on' => '2026-10-20'], 'Sabah');
    MarketDate::factory()->for(MarketCalendar::factory(), 'calendar')->create(['starts_on' => '2026-10-20']);

    expect(app(SendMarketDateReminders::class)())->toBe(1);
    Notification::assertSentToTimes($user, LocalEventComing::class, 1);
    expect(MarketDateReminder::query()->sole()->days_before)->toBe(14);
});

test('admins add, change and delete an event', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $calendar = MarketCalendar::query()->where('name', 'Local events')->firstOrFail();
    $payload = ['market_calendar_id' => $calendar->id, 'name' => 'BTS Concert', 'starts_on' => '2026-12-12', 'ends_on' => '2026-12-12', 'city' => 'Kuala Lumpur', 'may_change' => false, 'states' => ['Kuala Lumpur', 'Selangor']];

    $this->actingAs($admin)->post(route('admin.market-calendar.dates.store'), $payload)->assertSessionHasNoErrors();
    $date = $calendar->dates()->sole();
    expect($date->states->pluck('state')->all())->toBe(['Kuala Lumpur', 'Selangor']);

    $this->get(route('admin.market-calendar.index', ['year' => 2026]))
        ->assertInertia(fn (Assert $page) => $page->component('admin/market-calendar/index')->has('calendars', 5)->has('dates.data', 1)->where('dates.data.0.name', 'BTS Concert'));

    $property = Property::factory()->create();
    $date->reminders()->create(['property_id' => $property->id, 'days_before' => 60]);
    $this->put(route('admin.market-calendar.dates.update', $date), [...$payload, 'name' => 'BTS', 'states' => ['Selangor']])->assertSessionHasNoErrors();
    expect($date->refresh()->name)->toBe('BTS')
        ->and($date->states()->pluck('state')->all())->toBe(['Selangor'])
        ->and($date->reminders()->count())->toBe(1);

    $this->put(route('admin.market-calendar.dates.update', $date), [...$payload, 'starts_on' => '2026-12-11'])->assertSessionHasNoErrors();
    expect($date->reminders()->count())->toBe(0);

    $this->delete(route('admin.market-calendar.dates.destroy', $date));
    expect(MarketDate::query()->count())->toBe(0);
});

test('the admin list searches, filters and sorts the dates of a year', function (array $query, array $names) {
    localEvent(['name' => 'UMS Convocation', 'city' => 'Kota Kinabalu', 'starts_on' => '2026-11-29'], 'Sabah');
    localEvent(['name' => 'BTS Concert', 'starts_on' => '2026-12-12', 'may_change' => true], 'Kuala Lumpur');
    localEvent(['name' => 'Past fair', 'starts_on' => '2026-03-01'], 'Johor');
    localEvent(['name' => 'Next year', 'starts_on' => '2027-03-01']);
    MarketDate::factory()->for(feedCalendar(HolidaySource::MalaysiaPublicHolidays), 'calendar')->create(['name' => '100% Merdeka', 'starts_on' => '2026-08-31']);

    if (isset($query['filter']['calendar'])) {
        $query['filter']['calendar'] = MarketCalendar::query()->where('name', $query['filter']['calendar'])->value('id') ?? 0;
    }

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.market-calendar.index', ['year' => 2026, ...$query]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('dates.data', fn ($dates): bool => collect($dates)->pluck('name')->all() === $names)
            ->where('calendars.4.datesCount', 3));
})->with([
    'everything in date order' => [[], ['Past fair', '100% Merdeka', 'UMS Convocation', 'BTS Concert']],
    'latest first' => [['sort' => '-starts_on'], ['BTS Concert', 'UMS Convocation', '100% Merdeka', 'Past fair']],
    'part of a name' => [['filter' => ['search' => 'conv']], ['UMS Convocation']],
    'a city' => [['filter' => ['search' => 'kinabalu']], ['UMS Convocation']],
    'a state name' => [['filter' => ['search' => 'johor']], ['Past fair']],
    'a percent sign is plain text' => [['filter' => ['search' => '0%']], ['100% Merdeka']],
    'one calendar' => [['filter' => ['calendar' => 'Malaysia public holidays']], ['100% Merdeka']],
    'a deleted calendar is ignored' => [['filter' => ['calendar' => 'Gone']], ['Past fair', '100% Merdeka', 'UMS Convocation', 'BTS Concert']],
    'a state, with the dates that count everywhere' => [['filter' => ['state' => 'Sabah']], ['100% Merdeka', 'UMS Convocation']],
    'upcoming' => [['filter' => ['show' => 'upcoming']], ['UMS Convocation', 'BTS Concert']],
    'may change' => [['filter' => ['show' => 'may_change']], ['BTS Concert']],
]);

test('the admin list has 25 dates a page and keeps the filters', function () {
    MarketDate::factory()->count(26)->for(MarketCalendar::query()->where('name', 'Local events')->firstOrFail(), 'calendar')->create(['starts_on' => '2026-12-12']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.market-calendar.index', ['year' => 2026, 'filter' => ['show' => 'upcoming'], 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('dates.data', 1)
            ->where('dates.meta.total', 26)
            ->where('dates.meta.prev_page_url', fn (string $url): bool => str_contains(urldecode($url), 'filter[show]=upcoming') && str_contains($url, 'year=2026')));
});

test('an event with wrong dates or an unknown state is refused', function () {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.market-calendar.dates.store'), [
            'market_calendar_id' => 0, 'name' => '', 'starts_on' => '2026-12-12', 'ends_on' => '2026-12-11', 'may_change' => false, 'states' => ['Bali'],
        ])
        ->assertSessionHasErrors(['market_calendar_id', 'name', 'ends_on', 'states.0']);
});

test('admins add, change and delete a calendar with its dates', function () {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.market-calendar.calendars.store'), ['name' => 'Singapore', 'reminds_hotels' => true])
        ->assertSessionHasNoErrors();
    $calendar = MarketCalendar::query()->where('name', 'Singapore')->firstOrFail();
    MarketDate::factory()->for($calendar, 'calendar')->create();

    $this->post(route('admin.market-calendar.calendars.store'), ['name' => 'Singapore', 'reminds_hotels' => true])->assertSessionHasErrors('name');
    $this->put(route('admin.market-calendar.calendars.update', $calendar), ['name' => 'Singapore', 'reminds_hotels' => false])->assertSessionHasNoErrors();
    expect($calendar->refresh()->reminds_hotels)->toBeFalse();

    $this->delete(route('admin.market-calendar.calendars.destroy', $calendar));
    expect($calendar->exists())->toBeTrue()
        ->and(MarketCalendar::query()->whereKey($calendar->id)->exists())->toBeFalse()
        ->and(MarketDate::query()->count())->toBe(0);
});

test('dates and calendars a feed fills cannot be changed by hand', function () {
    $calendar = feedCalendar(HolidaySource::MalaysiaPublicHolidays);
    $date = MarketDate::factory()->for($calendar, 'calendar')->create(['name' => 'Hari Malaysia']);
    $payload = ['name' => 'Changed', 'starts_on' => '2026-12-12', 'ends_on' => '2026-12-12', 'may_change' => false, 'states' => []];
    $manual = MarketCalendar::factory()->create();
    $logged = Activity::query()->count();
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create());

    foreach ([
        ['post', route('admin.market-calendar.dates.store'), [...$payload, 'market_calendar_id' => $calendar->id]],
        ['put', route('admin.market-calendar.dates.update', $date), [...$payload, 'market_calendar_id' => $manual->id]],
        ['delete', route('admin.market-calendar.dates.destroy', $date), []],
        ['delete', route('admin.market-calendar.calendars.destroy', $calendar), []],
    ] as [$method, $url, $data]) {
        $this->{$method}($url, $data)->assertInertiaFlash('toast.type', 'error');
    }

    expect($calendar->dates()->sole()->name)->toBe('Hari Malaysia')
        ->and(Activity::query()->count())->toBe($logged);
});

test('an admin syncs the holidays by hand and hears how it went', function (array $answers, string $toast, int $dates) {
    fakeHolidayFeed($answers);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->from(route('admin.market-calendar.index'))
        ->post(route('admin.market-calendar.sync'))
        ->assertRedirect(route('admin.market-calendar.index'))
        ->assertInertiaFlash('toast.type', $toast);

    expect(MarketDate::query()->count())->toBe($dates);
})->with(function () {
    $school = fn (int $year): array => [['name' => 'Cuti', 'start_date' => "{$year}-03-05", 'end_date' => "{$year}-03-13", 'state_codes' => ['KDH']]];
    $public = fn (int $year): array => [publicHoliday('Hari Krismas', "{$year}-12-25")];
    // A dataset is built before TestCase freezes the clock, so the year of that clock is written here.
    $thisYear = 2026;
    $all = [];

    foreach ([$thisYear, $thisYear + 1] as $year) {
        $all += ["holidays {$year}" => $public($year), "school-holidays {$year}" => $school($year)];
    }

    return [
        'everything' => [$all, 'success', 4],
        'one feed down' => [["school-holidays {$thisYear}" => 500] + $all, 'warning', 3],
        'nothing' => [[], 'error', 0],
    ];
});

test('hotel staff cannot sync the holidays', function () {
    fakeHolidayFeed([]);

    $this->actingAs(User::factory()->owner()->create())->post(route('admin.market-calendar.sync'))->assertNotFound();
    Http::assertNothingSent();
});

test('only platform admins manage the calendars', function () {
    $this->actingAs(User::factory()->owner()->create())
        ->get(route('admin.market-calendar.index'))
        ->assertNotFound();
});
