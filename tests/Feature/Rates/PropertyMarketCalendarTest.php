<?php

use App\Actions\Rates\SendMarketDateReminders;
use App\Enums\PermissionEnum;
use App\Enums\PropertyStatus;
use App\Features\Kiosks;
use App\Features\MarketCalendar as MarketCalendarFeature;
use App\Models\MarketCalendar;
use App\Models\MarketDate;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\User;
use App\Notifications\LocalEventComing;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

/** A person at a new live property in Sabah. */
function rateManager(PermissionEnum ...$permissions): User
{
    $property = Property::factory()->create(['state_code' => 'Sabah', 'country_code' => 'MY', 'status' => PropertyStatus::Live]);
    PropertySetting::factory()->for($property)->create();
    Feature::for($property)->activate(MarketCalendarFeature::class);

    return User::factory()->for($property)->withPermissions($permissions ?: [PermissionEnum::RatesView, PermissionEnum::RatesManage])->create();
}

function ownDate(User $user, string $name = 'Staff party', string $startsOn = '2027-03-10'): MarketDate
{
    $calendar = MarketCalendar::factory()->create(['property_id' => $user->property_id, 'reminds_hotels' => true]);

    return MarketDate::factory()->for($calendar, 'calendar')->create(['name' => $name, 'starts_on' => $startsOn, 'ends_on' => $startsOn]);
}

/** @return array<string, mixed> */
function datePayload(MarketCalendar $calendar, array $changes = []): array
{
    return ['market_calendar_id' => $calendar->id, 'name' => 'Wedding fair', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-11', 'city' => null, 'may_change' => false, 'states' => [], ...$changes];
}

test('adding a date never creates a calendar', function () {
    $user = rateManager();
    $payload = [...datePayload(new MarketCalendar), 'calendar_name' => 'Our events', 'reminds_hotels' => true];

    $this->actingAs($user)->post(route('rates.market-calendar.dates.store', $user->property), $payload)->assertSessionHasErrors('market_calendar_id');

    expect($user->property->marketCalendars()->count())->toBe(0);
});

test('a property adds, changes and deletes its own calendar and dates', function () {
    $user = rateManager();
    $property = $user->property;

    $this->actingAs($user)->post(route('rates.market-calendar.calendars.store', $property), ['name' => 'Our events', 'reminds_hotels' => true])->assertSessionHasNoErrors();
    $calendar = $property->marketCalendars()->sole();
    $this->put(route('rates.market-calendar.calendars.update', [$property, $calendar]), ['name' => 'Our dates', 'reminds_hotels' => false])->assertSessionHasNoErrors();

    // States sent by hand are dropped: the date always counts for its own property.
    $this->post(route('rates.market-calendar.dates.store', $property), datePayload($calendar, ['states' => ['Johor']]))->assertSessionHasNoErrors();
    $date = $property->marketDates()->sole();
    $this->put(route('rates.market-calendar.dates.update', [$property, $date]), datePayload($calendar, ['name' => 'Food fair']))->assertSessionHasNoErrors();

    expect($calendar->refresh()->only('name', 'reminds_hotels'))->toBe(['name' => 'Our dates', 'reminds_hotels' => false])
        ->and($date->refresh()->name)->toBe('Food fair')
        ->and($date->states)->toBeEmpty()
        ->and(Activity::query()->where('event', 'market_date.created')->sole()->properties['property_id'])->toBe($property->id);

    $this->get(route('rates.market-calendar.index', [$property, 'year' => 2027]))
        ->assertInertia(fn (Assert $page) => $page->component('rates/market-calendar')
            ->where('canManage', true)
            ->has('calendars', 6)
            ->where('calendars.0.ownedByProperty', true)
            ->where('calendars.0.datesCount', 1)
            ->where('dates.data.0.name', 'Food fair'));

    $this->delete(route('rates.market-calendar.dates.destroy', [$property, $date]));
    $this->assertModelMissing($date);
    $this->delete(route('rates.market-calendar.calendars.destroy', [$property, $calendar]));
    $this->assertModelMissing($calendar);
});

test('the page of a property has the shared dates of its state', function () {
    $user = rateManager();
    $shared = MarketCalendar::query()->where('name', 'Local events')->firstOrFail();
    MarketDate::factory()->for($shared, 'calendar')->inStates('Sabah')->create(['name' => 'UMS Convocation', 'starts_on' => '2027-11-29', 'ends_on' => '2027-11-29']);
    MarketDate::factory()->for($shared, 'calendar')->inStates('Johor')->create(['name' => 'JB Fair', 'starts_on' => '2027-11-29', 'ends_on' => '2027-11-29']);

    $this->actingAs($user)->get(route('rates.market-calendar.index', [$user->property, 'year' => 2027]))
        ->assertInertia(fn (Assert $page) => $page->has('dates.data', 1)->where('dates.data.0.name', 'UMS Convocation')
            ->where('calendars', fn ($calendars) => collect($calendars)->firstWhere('id', $shared->id)['datesCount'] === 1));
});

test('the page names the state of the property, and asks for one that is missing or unknown', function (?string $country, ?string $state, ?string $shown, bool $needsState) {
    $user = rateManager();
    $user->property->forceFill(['country_code' => $country, 'state_code' => $state])->save();

    $this->actingAs($user)->get(route('rates.market-calendar.index', $user->property))
        ->assertInertia(fn (Assert $page) => $page->where('hotelState', $shown)->where('needsState', $needsState)->where('canSetState', false));
})->with([
    'a state on the list' => ['MY', 'Sabah', 'Sabah', false],
    'no state' => ['MY', null, null, true],
    'a state not on the list' => ['MY', 'Penang', null, true],
    'another country' => ['SG', null, null, false],
]);

test('only the property sees its own dates', function () {
    $owner = rateManager();
    $other = rateManager();
    ownDate($owner);

    $names = fn (User $user): array => collect($this->actingAs($user)
        ->get(route('rates.calendar', [$user->property, 'from' => '2027-03-08', 'to' => '2027-03-14']))
        ->inertiaProps('calendar.marketDates'))->pluck('name')->all();

    expect($names($owner))->toBe(['Staff party'])->and($names($other))->toBe([]);

    $this->get(route('rates.market-calendar.index', [$other->property, 'year' => 2027]))
        ->assertInertia(fn (Assert $page) => $page->has('calendars', 5)->has('dates.data', 0));
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.market-calendar.index', ['year' => 2027]))
        ->assertInertia(fn (Assert $page) => $page->has('calendars', 5)->has('dates.data', 0));
});

test('a property cannot change a shared calendar or one of another property', function (bool $shared) {
    $user = rateManager();
    $date = $shared
        ? MarketDate::factory()->for(MarketCalendar::query()->where('name', 'China holidays')->firstOrFail(), 'calendar')->create(['name' => 'Staff party'])
        : ownDate(rateManager());
    $property = $user->property;
    $own = ownDate($user);

    $this->actingAs($user);
    $this->put(route('rates.market-calendar.calendars.update', [$property, $date->calendar]), ['name' => 'Taken', 'reminds_hotels' => true])->assertNotFound();
    $this->delete(route('rates.market-calendar.calendars.destroy', [$property, $date->calendar]))->assertNotFound();
    $this->put(route('rates.market-calendar.dates.update', [$property, $date]), datePayload($own->calendar))->assertNotFound();
    $this->delete(route('rates.market-calendar.dates.destroy', [$property, $date]))->assertNotFound();
    $this->post(route('rates.market-calendar.dates.store', $property), datePayload($date->calendar))->assertSessionHasErrors('market_calendar_id');
    $this->put(route('rates.market-calendar.dates.update', [$property, $own]), datePayload($date->calendar))->assertSessionHasErrors('market_calendar_id');

    expect($date->refresh()->name)->toBe('Staff party')->and($date->calendar->dates()->count())->toBe(1);
})->with(['shared' => true, 'another property' => false]);

test('a property adds dates to Local events that only it sees', function () {
    $user = rateManager();
    $property = $user->property;
    $other = rateManager();
    $local = MarketCalendar::query()->where('name', 'Local events')->firstOrFail();
    $shared = MarketDate::factory()->for($local, 'calendar')->create(['name' => 'UMS Convocation', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10']);

    $this->actingAs($user)->post(route('rates.market-calendar.dates.store', $property), datePayload($local))->assertSessionHasNoErrors();
    $date = $property->marketDates()->sole();
    $this->put(route('rates.market-calendar.dates.update', [$property, $date]), datePayload($local, ['name' => 'Food fair']))->assertSessionHasNoErrors();

    $names = fn (User $reader, string $url): array => collect($this->actingAs($reader)->get($url)->inertiaProps('dates.data'))->pluck('name')->all();
    expect($names($user, route('rates.market-calendar.index', [$property, 'year' => 2027])))->toBe(['Food fair', 'UMS Convocation'])
        ->and($names($other, route('rates.market-calendar.index', [$other->property, 'year' => 2027])))->toBe(['UMS Convocation'])
        ->and($names(User::factory()->admin()->create(), route('admin.market-calendar.index', ['year' => 2027])))->toBe(['UMS Convocation']);

    // Nobody else changes it, and the property does not change what Estatell added.
    $this->delete(route('admin.market-calendar.dates.destroy', $date))->assertNotFound();
    $this->put(route('admin.market-calendar.dates.update', $date), datePayload($local))->assertNotFound();
    $this->actingAs($other)->delete(route('rates.market-calendar.dates.destroy', [$other->property, $date]))->assertNotFound();
    $this->actingAs($user)->delete(route('rates.market-calendar.dates.destroy', [$property, $shared]))->assertNotFound();

    $this->delete(route('rates.market-calendar.dates.destroy', [$property, $date]));
    $this->assertModelMissing($date);
    $this->assertModelExists($shared);
});

test('admins cannot delete Local events, which holds dates of properties', function () {
    $local = MarketCalendar::query()->where('name', 'Local events')->firstOrFail();

    $this->actingAs(User::factory()->admin()->create())->delete(route('admin.market-calendar.calendars.destroy', $local));

    $this->assertModelExists($local);
});

test('a property chooses which shared calendars are on its rate calendar', function () {
    $user = rateManager();
    $property = $user->property;
    $other = rateManager();
    $calendars = MarketCalendar::query()->get()->keyBy('name');
    foreach (['Malaysia public holidays', 'China holidays'] as $name) {
        MarketDate::factory()->for($calendars[$name], 'calendar')->create(['name' => $name, 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-10']);
    }
    $onCalendar = fn (User $reader): array => collect($this->actingAs($reader)
        ->get(route('rates.calendar', [$reader->property, 'from' => '2027-03-08', 'to' => '2027-03-14']))
        ->inertiaProps('calendar.marketDates'))->pluck('name')->all();
    $choose = fn (string $name, bool $shown) => $this->actingAs($user)
        ->put(route('rates.market-calendar.calendars.shown', [$property, $calendars[$name]]), ['shown' => $shown])->assertSessionHasNoErrors();

    expect($onCalendar($user))->toBe(['Malaysia public holidays']);

    $choose('China holidays', true);
    $choose('Malaysia public holidays', false);
    expect($onCalendar($user))->toBe(['China holidays'])->and($onCalendar($other))->toBe(['Malaysia public holidays']);

    // A hidden calendar keeps its card, and its dates are listed only when it is picked.
    $page = fn (array $filter = []) => $this->actingAs($user)->get(route('rates.market-calendar.index', [$property, 'year' => 2027, 'filter' => $filter]));
    $page()->assertInertia(fn (Assert $page) => $page->has('calendars', 5)->has('dates.data', 1)->where('dates.data.0.name', 'China holidays')
        ->where('calendars', fn ($cards) => collect($cards)->pluck('shown', 'name')->all() === [
            'Malaysia public holidays' => false, 'Malaysia school holidays' => true, 'China holidays' => true, 'UK holidays' => false, 'Local events' => true,
        ]));
    $page(['calendar' => $calendars['Malaysia public holidays']->id])
        ->assertInertia(fn (Assert $page) => $page->has('dates.data', 1)->where('dates.data.0.name', 'Malaysia public holidays'));

    $choose('Malaysia public holidays', true);
    expect($onCalendar($user))->toBe(['China holidays', 'Malaysia public holidays']);

    $entries = $this->actingAs(User::factory()->admin()->create())->get(route('admin.market-calendar.history'))->inertiaProps('entries.data');
    expect(collect($entries)->pluck('action')->all())->toBe(['shown', 'hidden', 'shown'])
        ->and($entries[0]['propertyCode'])->toBe($property->code);
});

test('only staff who manage rates choose the calendars, and only shared ones', function () {
    $viewer = rateManager(PermissionEnum::RatesView);
    $shared = MarketCalendar::query()->where('name', 'China holidays')->firstOrFail();
    $this->actingAs($viewer)->put(route('rates.market-calendar.calendars.shown', [$viewer->property, $shared]), ['shown' => true])->assertForbidden();

    $user = rateManager();
    foreach ([ownDate($user), ownDate(rateManager())] as $date) {
        $this->actingAs($user)->put(route('rates.market-calendar.calendars.shown', [$user->property, $date->calendar]), ['shown' => false])->assertNotFound();
    }
});

test('a hidden calendar sends no reminders to that property', function () {
    Notification::fake();
    $this->travelTo('2027-01-10 09:00');
    $user = rateManager();
    $other = rateManager();
    $local = MarketCalendar::query()->where('name', 'Local events')->firstOrFail();
    MarketDate::factory()->for($local, 'calendar')->create(['starts_on' => '2027-03-01', 'ends_on' => '2027-03-01']);

    $this->actingAs($user)->put(route('rates.market-calendar.calendars.shown', [$user->property, $local]), ['shown' => false]);

    expect(app(SendMarketDateReminders::class)())->toBe(1);
    Notification::assertNotSentTo($user, LocalEventComing::class);
    Notification::assertSentTo($other, LocalEventComing::class);
});

test('admins cannot change the calendar of a property on the admin page', function () {
    $date = ownDate(rateManager());

    $this->actingAs(User::factory()->admin()->create());
    $this->put(route('admin.market-calendar.calendars.update', $date->calendar), ['name' => 'Taken', 'reminds_hotels' => true])->assertNotFound();
    $this->delete(route('admin.market-calendar.calendars.destroy', $date->calendar))->assertNotFound();
    $this->put(route('admin.market-calendar.dates.update', $date), datePayload(MarketCalendar::query()->where('name', 'Local events')->firstOrFail()))->assertNotFound();
    $this->delete(route('admin.market-calendar.dates.destroy', $date))->assertNotFound();
    $this->post(route('admin.market-calendar.dates.store'), datePayload($date->calendar))->assertSessionHasErrors('market_calendar_id');

    $this->assertModelExists($date);
});

test('a name is taken only within the property', function () {
    $user = rateManager();
    MarketCalendar::factory()->create(['property_id' => rateManager()->property_id, 'name' => 'Our events']);
    $url = route('rates.market-calendar.calendars.store', $user->property);

    $this->actingAs($user)->post($url, ['name' => 'Our events', 'reminds_hotels' => true])->assertSessionHasNoErrors();
    $this->post($url, ['name' => 'Our events', 'reminds_hotels' => true])->assertSessionHasErrors('name');
});

test('staff who only view rates see the page but change nothing', function () {
    $user = rateManager(PermissionEnum::RatesView);
    $date = ownDate($user);

    $this->actingAs($user)->get(route('rates.market-calendar.index', $user->property))
        ->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->post(route('rates.market-calendar.calendars.store', $user->property), ['name' => 'Mine', 'reminds_hotels' => true])->assertForbidden();
    $this->delete(route('rates.market-calendar.dates.destroy', [$user->property, $date]))->assertForbidden();
});

test('a date the property added to a shared calendar reminds only that property, and its own calendar sends none', function () {
    Notification::fake();
    $this->travelTo('2027-01-10 09:00');
    $owner = rateManager();
    $other = rateManager();
    $local = MarketCalendar::query()->where('name', 'Local events')->firstOrFail();
    MarketDate::factory()->for($local, 'calendar')->create(['property_id' => $owner->property_id, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-01']);
    ownDate($other, startsOn: '2027-03-01');

    expect(app(SendMarketDateReminders::class)())->toBe(1);
    Notification::assertSentTo($owner, LocalEventComing::class);
    Notification::assertNotSentTo($other, LocalEventComing::class);
});

test('a property cannot turn on reminders for its own calendar', function () {
    $user = rateManager();

    $this->actingAs($user)->post(route('rates.market-calendar.calendars.store', $user->property), ['name' => 'Our events', 'reminds_hotels' => true])->assertSessionHasNoErrors();

    expect($user->property->marketCalendars()->sole()->reminds_hotels)->toBeFalse();
});

test('admins see who added, changed and deleted calendars and dates', function () {
    $user = rateManager();
    $property = $user->property;
    $admin = User::factory()->admin()->create(['name' => 'Aina Admin']);
    $shared = MarketCalendar::query()->where('name', 'Local events')->firstOrFail();

    $this->travelTo('2027-01-01 10:00');
    $this->actingAs($admin)->post(route('admin.market-calendar.dates.store'), datePayload($shared, ['name' => 'BTS Concert', 'states' => ['Selangor', 'Johor']]));
    $this->travelTo('2027-01-01 11:00');
    $this->actingAs($user)->post(route('rates.market-calendar.calendars.store', $property), ['name' => 'Our events', 'reminds_hotels' => true]);
    $calendar = $property->marketCalendars()->sole();
    $this->travelTo('2027-01-01 12:00');
    $this->post(route('rates.market-calendar.dates.store', $property), datePayload($calendar));
    $date = $property->marketDates()->sole();
    $this->travelTo('2027-01-01 13:00');
    $this->put(route('rates.market-calendar.dates.update', [$property, $date]), datePayload($calendar, ['starts_on' => '2027-03-11', 'city' => 'Tawau']));
    $this->travelTo('2027-01-01 14:00');
    $this->delete(route('rates.market-calendar.calendars.destroy', [$property, $calendar]));

    $names = fn (array $filter): array => collect($this->actingAs($admin)
        ->get(route('admin.market-calendar.history', ['filter' => $filter]))->inertiaProps('entries.data'))
        ->map(fn (array $row): string => $row['action'].' '.$row['name'])->all();

    $this->actingAs($admin)->get(route('admin.market-calendar.history'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/market-calendar/history')
            ->has('entries.data', 5)
            ->where('entries.data.0.action', 'deleted')
            ->where('entries.data.0.details.0', ['label' => 'Dates deleted with it', 'from' => null, 'to' => '1'])
            ->where('entries.data.1.causerName', $user->name)
            ->where('entries.data.1.propertyCode', $property->code)
            ->where('entries.data.1.details', [
                ['label' => 'Dates', 'from' => '10 Mar 2027 – 11 Mar 2027', 'to' => '11 Mar 2027'],
                ['label' => 'City', 'from' => 'Empty', 'to' => 'Tawau'],
            ])
            ->where('entries.data.4.causerName', 'Aina Admin')
            ->where('entries.data.4.property', null)
            ->where('entries.data.4.details.2', ['label' => 'States', 'from' => null, 'to' => 'Johor, Selangor']));

    expect($names(['kept_by' => 'estatell']))->toBe(['created BTS Concert'])
        ->and($names(['kept_by' => 'hotels']))->toHaveCount(4)
        ->and($names(['search' => 'aina']))->toBe(['created BTS Concert'])
        ->and($names(['search' => 'wedding']))->toBe(['updated Wedding fair', 'created Wedding fair'])
        ->and($names(['search' => $property->code]))->toHaveCount(4);
});

test('only admins see the history', function () {
    $this->actingAs(rateManager())->get(route('admin.market-calendar.history'))->assertNotFound();
});

test('with the feature off the property has no page, no dates on its rate calendar and keeps its own dates', function () {
    $user = rateManager();
    $property = $user->property;
    $date = ownDate($user);
    $rateCalendar = route('rates.calendar', [$property, 'from' => '2027-03-08', 'to' => '2027-03-14']);

    Feature::for($property)->deactivate(MarketCalendarFeature::class);

    $this->actingAs($user)->get($rateCalendar)
        ->assertInertia(fn (Assert $page) => $page->where('marketCalendarOn', false)->has('calendar.marketDates', 0));
    $this->get(route('rates.market-calendar.index', $property))->assertNotFound();
    $this->post(route('rates.market-calendar.dates.store', $property), datePayload($date->calendar))->assertNotFound();
    $this->delete(route('rates.market-calendar.dates.destroy', [$property, $date]))->assertNotFound();
    $this->assertModelExists($date);

    Feature::for($property)->activate(MarketCalendarFeature::class);

    $this->get($rateCalendar)
        ->assertInertia(fn (Assert $page) => $page->where('marketCalendarOn', true)->has('calendar.marketDates', 1));
});

test('a property with the feature off gets no reminders', function () {
    Notification::fake();
    $this->travelTo('2027-01-10 09:00');
    $off = rateManager();
    $on = rateManager();
    MarketDate::factory()->for(MarketCalendar::query()->where('name', 'Local events')->firstOrFail(), 'calendar')->create(['starts_on' => '2027-03-01', 'ends_on' => '2027-03-01']);
    Feature::for($off->property)->deactivate(MarketCalendarFeature::class);

    expect(app(SendMarketDateReminders::class)())->toBe(1);
    Notification::assertNotSentTo($off, LocalEventComing::class);
    Notification::assertSentTo($on, LocalEventComing::class);
});

test('the feature is off for a new property and the migration turns it off for existing ones', function () {
    $property = Property::factory()->create();
    expect(Feature::for($property)->active(MarketCalendarFeature::class))->toBeFalse();

    Feature::for($property)->activate([MarketCalendarFeature::class, Kiosks::class]);
    (include database_path('migrations/2026_12_23_010000_turn_off_market_calendar_for_every_property.php'))->up();
    Feature::flushCache();

    expect(Feature::for($property)->active(MarketCalendarFeature::class))->toBeFalse()
        ->and(Feature::for($property)->active(Kiosks::class))->toBeTrue();
});
