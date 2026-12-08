<?php

use App\Enums\BuiltinReservationView;
use App\Enums\DefaultRoleEnum;
use App\Enums\RemarkKind;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewIcon;
use App\Enums\ReservationViewRule;
use App\Models\BookingSource;
use App\Models\BusinessDate;
use App\Models\Company;
use App\Models\MarketSegment;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationView;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->owner = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $this->property = $this->owner->property;
    PropertySetting::factory()->for($this->property)->create();
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-12']);
});

/**
 * @param  array<string, mixed>  $parameters
 */
function viewUrl(Property $property, string $name, array $parameters = []): string
{
    return route("reservations.views.{$name}", ['property' => $property->code, ...$parameters]);
}

/**
 * @return list<string> The keys of the stored views in position order.
 */
function storedViewKeys(Property $property): array
{
    return ReservationView::query()->where('property_id', $property->id)->orderBy('position')->get()
        ->map(fn (ReservationView $view): string => $view->builtin_key->value ?? (string) $view->id)
        ->all();
}

test('only settings.manage may change views, and another property or an unknown key is 404', function () {
    $viewer = User::factory()->for($this->property)->withPermissions(['reservations.view'])->create();
    $other = ReservationView::factory()->create();

    $this->actingAs($viewer)->post(viewUrl($this->property, 'store'), ['name' => 'Mine', 'icon' => 'star'])->assertForbidden();
    $this->actingAs($viewer)->put(viewUrl($this->property, 'update', ['viewKey' => 'diet']), ['name' => 'Kitchen'])->assertForbidden();
    $this->actingAs($viewer)->post(viewUrl($this->property, 'hide', ['viewKey' => 'diet']))->assertForbidden();
    $this->actingAs($this->owner)->put(viewUrl($this->property, 'update', ['viewKey' => (string) $other->id]), ['name' => 'Kitchen'])->assertNotFound();
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'hide', ['viewKey' => 'nonsense']))->assertNotFound();
    $this->actingAs($this->owner)->post(viewUrl($other->property, 'hide', ['viewKey' => 'diet']))->assertNotFound();

    expect(ReservationView::query()->where('property_id', $this->property->id)->count())->toBe(0);
});

test('saving the screen keeps the open rule, filters and sort, with dates relative to the business date', function () {
    [$phone, $email] = BookingSource::factory()->count(2)->create(['property_id' => $this->property->id])->all();

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), [
        'name' => ' Phone, next week ',
        'icon' => 'briefcase',
        'filter' => ['source' => "{$phone->id},{$email->id}", 'remark' => 'dietary,payment', 'statuses' => 'confirmed,in_house', 'stay' => '2026-10-12_2026-10-18'],
        'sort' => '-total',
    ])->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Phone, next week saved.']);

    $view = ReservationView::query()->with('statuses')->sole();

    expect($view->name)->toBe('Phone, next week')
        ->and($view->builtin_key)->toBeNull()
        ->and($view->icon)->toBe(ReservationViewIcon::Briefcase)
        ->and($view->rule)->toBe(ReservationViewRule::All)
        ->and($view->position)->toBe(5)
        ->and($view->bookingSources->modelKeys())->toEqualCanonicalizing([$phone->id, $email->id])
        ->and($view->remarkKinds->pluck('kind')->all())->toEqualCanonicalizing([RemarkKind::Dietary, RemarkKind::Payment])
        ->and($view->statuses->pluck('status')->all())->toEqualCanonicalizing([ReservationStatus::Confirmed, ReservationStatus::InHouse])
        ->and([$view->date_offset_days, $view->date_span_days])->toBe([0, 7])
        ->and($view->sort)->toBe('-total')
        ->and(Activity::query()->where('event', 'reservation_view.created')->count())->toBe(1);
});

test('saving an arrivals screen keeps the rule and Everyone, and all dates or an open end keep no span', function () {
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'Everyone in', 'icon' => 'log-in', 'filter' => ['tab' => 'arrivals', 'movement' => 'all']])
        ->assertRedirect();
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'Ever', 'icon' => 'clock', 'filter' => ['stay' => 'all']]);
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'From today', 'icon' => 'clock']);

    $views = ReservationView::query()->orderBy('id')->get();

    expect($views[0]->rule)->toBe(ReservationViewRule::Arrivals)
        ->and($views[0]->shows_everyone)->toBeTrue()
        ->and([$views[0]->date_offset_days, $views[0]->date_span_days])->toBe([0, null])
        ->and([$views[1]->date_offset_days, $views[1]->date_span_days])->toBe([null, null])
        ->and([$views[2]->date_offset_days, $views[2]->date_span_days])->toBe([0, null])
        ->and($views->pluck('position')->all())->toBe([5, 6, 7]);
});

test('a view name is unique in the property ignoring case, built-in names included', function () {
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'diet', 'icon' => 'star'])
        ->assertSessionHasErrors('name');
    ReservationView::factory()->for($this->property)->create(['name' => 'VIP']);
    $this->actingAs($this->owner)->put(viewUrl($this->property, 'update', ['viewKey' => 'arrivals']), ['name' => 'vip'])
        ->assertSessionHasErrors('name');
    $this->actingAs($this->owner)->put(viewUrl($this->property, 'update', ['viewKey' => 'arrivals']), ['name' => 'arrivals', 'icon' => 'flag'])
        ->assertSessionHasNoErrors();

    expect(ReservationView::query()->count())->toBe(2);
});

test('renaming a built-in view gives it a row with its code values, and the list shows it', function () {
    $this->actingAs($this->owner)->put(viewUrl($this->property, 'update', ['viewKey' => 'diet']), ['name' => 'Kitchen', 'icon' => 'star'])
        ->assertRedirect(route('reservations.index', ['property' => $this->property->code, 'filter' => ['tab' => 'diet']]));

    $diet = ReservationView::query()->with('statuses')->sole();

    expect($diet->builtin_key)->toBe(BuiltinReservationView::Diet)
        ->and($diet->name)->toBe('Kitchen')
        ->and($diet->remarkKinds->pluck('kind')->all())->toBe([RemarkKind::Dietary])
        ->and($diet->position)->toBe(4)
        ->and($diet->statuses->pluck('status')->all())->toEqualCanonicalizing([ReservationStatus::Confirmed, ReservationStatus::InHouse, ReservationStatus::Completed]);

    $this->actingAs($this->owner)->get(route('reservations.index', ['property' => $this->property->code]))
        ->assertInertia(fn (Assert $page) => $page->where('views.4.name', 'Kitchen')->where('views.4.icon', 'star')->where('canManageViews', true));
});

test('saving the screen to a view keeps its name, icon and rule, and the page keeps the search', function () {
    $phone = BookingSource::factory()->create(['property_id' => $this->property->id]);

    $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => 'diet']), [
        'filter' => ['tab' => 'diet', 'search' => 'Lim', 'statuses' => 'cancelled', 'source' => (string) $phone->id, 'remark' => 'any', 'stay' => '2026-10-13_2026-10-13'],
        'sort' => '-booked',
    ])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Diet saved.'])
        ->assertRedirect(route('reservations.index', ['property' => $this->property->code, 'filter' => ['tab' => 'diet', 'search' => 'Lim']]));

    $diet = ReservationView::query()->with('statuses')->sole();

    expect($diet->only(['name', 'icon', 'rule', 'date_offset_days', 'date_span_days', 'sort']))->toBe([
        'name' => 'Diet', 'icon' => ReservationViewIcon::Utensils, 'rule' => ReservationViewRule::All,
        'date_offset_days' => 1, 'date_span_days' => 1, 'sort' => '-booked',
    ])
        ->and($diet->bookingSources->modelKeys())->toBe([$phone->id])
        ->and($diet->remarkKinds()->count())->toBe(0)
        ->and($diet->statuses->pluck('status')->all())->toBe([ReservationStatus::Cancelled]);
});

test('saving an arrivals screen to its view keeps the day and Everyone', function () {
    $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => 'arrivals']), ['filter' => ['tab' => 'arrivals', 'day' => '2026-10-13', 'movement' => 'all']]);

    expect(ReservationView::query()->sole()->only(['rule', 'date_offset_days', 'date_span_days', 'shows_everyone']))->toBe([
        'rule' => ReservationViewRule::Arrivals, 'date_offset_days' => 1, 'date_span_days' => null, 'shows_everyone' => true,
    ]);
});

test('only quick dates or the dates of the view can be saved to it', function () {
    $refused = ['type' => 'error', 'message' => 'Pick a quick date to save. Other calendar dates cannot be saved.'];
    $custom = ReservationView::factory()->for($this->property)->create(['rule' => ReservationViewRule::All, 'date_offset_days' => 7, 'date_span_days' => 3, 'sort' => 'arrival']);
    $viewer = User::factory()->for($this->property)->withPermissions(['reservations.view'])->create();

    $this->actingAs($viewer)->put(viewUrl($this->property, 'screen', ['viewKey' => 'diet']))->assertForbidden();

    foreach (['2026-10-20_2026-10-25', '_2026-10-20', '2026-10-10_'] as $stay) {
        $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => 'all']), ['filter' => ['stay' => $stay]])->assertInertiaFlash('toast', $refused);
    }

    $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => 'arrivals']), ['filter' => ['day' => '2026-10-20']])->assertInertiaFlash('toast', $refused);

    expect(Activity::query()->where('event', 'reservation_view.updated')->count())->toBe(0);

    $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => (string) $custom->id]), ['sort' => '-total']);

    expect($custom->refresh()->only(['date_offset_days', 'date_span_days', 'sort']))->toBe(['date_offset_days' => 7, 'date_span_days' => 3, 'sort' => '-total']);
});

test('moving a view saves every position, and the first view cannot move left', function () {
    $custom = ReservationView::factory()->for($this->property)->create(['position' => 5]);

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'move', ['viewKey' => 'in_house']), ['direction' => 'left'])->assertRedirect();

    expect(storedViewKeys($this->property))->toBe(['all', 'arrivals', 'in_house', 'departures', 'diet', (string) $custom->id]);

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'move', ['viewKey' => 'all']), ['direction' => 'left'])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'The views changed. Reload the page and try again.']);
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'move', ['viewKey' => (string) $custom->id]), ['direction' => 'up'])
        ->assertSessionHasErrors('direction');

    expect(Activity::query()->where('event', 'reservation_view.moved')->count())->toBe(1);
});

test('a move skips hidden views', function () {
    ReservationView::factory()->for($this->property)->builtin(BuiltinReservationView::Departures)->hidden()->create();

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'move', ['viewKey' => 'in_house']), ['direction' => 'left']);

    expect(storedViewKeys($this->property))->toBe(['all', 'in_house', 'arrivals', 'departures', 'diet']);
});

test('hiding a view lists it under hidden views, showing puts it back, and the last tab stays', function () {
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'hide', ['viewKey' => 'diet']))
        ->assertRedirect(route('reservations.index', ['property' => $this->property->code]));

    $this->actingAs($this->owner)->get(route('reservations.index', ['property' => $this->property->code]))
        ->assertInertia(fn (Assert $page) => $page->has('views', 4)->has('hiddenViews', 1)->where('hiddenViews.0.key', 'diet')->where('hiddenViews.0.count', null));

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'show', ['viewKey' => 'diet']))
        ->assertRedirect(route('reservations.index', ['property' => $this->property->code, 'filter' => ['tab' => 'diet']]));

    expect(ReservationView::query()->sole()->is_hidden)->toBeFalse();

    foreach (['all', 'arrivals', 'departures', 'in_house'] as $key) {
        $this->actingAs($this->owner)->post(viewUrl($this->property, 'hide', ['viewKey' => $key]));
    }

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'hide', ['viewKey' => 'diet']))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'At least one view stays on the tab bar.']);

    expect(ReservationView::query()->where('is_hidden', false)->pluck('builtin_key')->all())->toBe([BuiltinReservationView::Diet]);
});

test('hiding a view that is already hidden says the views changed', function () {
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'hide', ['viewKey' => 'diet']));

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'hide', ['viewKey' => 'diet']))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'The views changed. Reload the page and try again.']);
});

test('a custom view can be deleted, a built-in one only hidden', function () {
    $custom = ReservationView::factory()->for($this->property)->create(['name' => 'VIP']);
    $custom->statuses()->create(['status' => ReservationStatus::Confirmed]);

    $this->actingAs($this->owner)->delete(viewUrl($this->property, 'destroy', ['viewKey' => (string) $custom->id]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'VIP deleted.']);
    $this->actingAs($this->owner)->delete(viewUrl($this->property, 'destroy', ['viewKey' => 'diet']))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Diet is built in. Hide it instead.']);

    expect(ReservationView::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', 'reservation_view.deleted')->count())->toBe(1);
});

test('a new view can start from a saved view, with its values and not those on screen', function () {
    $source = ReservationView::factory()->for($this->property)->withRemarks(RemarkKind::Payment)->create([
        'name' => 'Next week', 'rule' => ReservationViewRule::All, 'date_offset_days' => 7, 'date_span_days' => 7, 'sort' => '-total',
    ]);
    $source->statuses()->create(['status' => ReservationStatus::Confirmed]);

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'Copy', 'icon' => 'star', 'filter' => ['tab' => (string) $source->id]])
        ->assertSessionHasNoErrors();

    $copy = ReservationView::query()->with('statuses')->where('name', 'Copy')->sole();

    expect($copy->only(['rule', 'date_offset_days', 'date_span_days', 'sort']))->toBe($source->only(['rule', 'date_offset_days', 'date_span_days', 'sort']))
        ->and($copy->remarkKinds()->pluck('kind')->all())->toBe([RemarkKind::Payment])
        ->and($copy->statuses->pluck('status')->all())->toBe([ReservationStatus::Confirmed]);
});

test('resetting a changed built-in view restores its values and keeps its place', function () {
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'move', ['viewKey' => 'diet']), ['direction' => 'left']);
    $index = route('reservations.index', ['property' => $this->property->code]);

    $this->actingAs($this->owner)->get($index)->assertInertia(fn (Assert $page) => $page->where('views.3.key', 'diet')->where('views.3.isChanged', false));

    $this->actingAs($this->owner)->put(viewUrl($this->property, 'update', ['viewKey' => 'diet']), ['name' => 'Kitchen', 'icon' => 'star']);
    $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => 'diet']), ['filter' => ['statuses' => 'confirmed', 'remark' => 'any', 'stay' => 'all'], 'sort' => '-total']);
    $this->actingAs($this->owner)->get($index)->assertInertia(fn (Assert $page) => $page->where('views.3.isChanged', true)->where('views.0.isChanged', false));

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'reset', ['viewKey' => 'diet']))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Diet reset to its default.']);

    $diet = ReservationView::query()->with('statuses')->where('builtin_key', 'diet')->sole();

    expect($diet->only(['name', 'icon', 'date_offset_days', 'sort', 'position']))->toBe([
        'name' => 'Diet', 'icon' => ReservationViewIcon::Utensils, 'date_offset_days' => 0, 'sort' => 'arrival', 'position' => 3,
    ])
        ->and($diet->remarkKinds()->pluck('kind')->all())->toBe([RemarkKind::Dietary])
        ->and($diet->statuses->pluck('status')->all())->toEqualCanonicalizing([ReservationStatus::Confirmed, ReservationStatus::InHouse, ReservationStatus::Completed])
        ->and(Activity::query()->where('event', 'reservation_view.reset')->count())->toBe(1);
});

test('a view keeps its companies, sales people and segments, a copy takes them, and a reset removes them', function () {
    $company = Company::factory()->create(['property_id' => $this->property->id]);
    $segment = MarketSegment::factory()->create(['property_id' => $this->property->id]);
    Reservation::factory()->create(['property_id' => $this->property->id, 'company_id' => $company->id, 'market_segment_id' => $segment->id, 'sales_person_id' => $this->owner->id]);
    $picks = fn (ReservationView $view): array => [$view->companies()->allRelatedIds()->all(), $view->salesPeople()->allRelatedIds()->all(), $view->marketSegments()->allRelatedIds()->all()];
    $saved = [[$company->id], [$this->owner->id], [$segment->id]];

    $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => 'all']), [
        'filter' => ['company' => (string) $company->id, 'sales_person' => (string) $this->owner->id, 'segment' => (string) $segment->id],
    ]);
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'Copy', 'icon' => 'star', 'filter' => ['tab' => 'all']])->assertSessionHasNoErrors();

    $all = ReservationView::query()->where('builtin_key', 'all')->sole();
    expect($picks($all))->toBe($saved)
        ->and($picks(ReservationView::query()->where('name', 'Copy')->sole()))->toBe($saved);

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'reset', ['viewKey' => 'all']));

    expect($picks($all))->toBe([[], [], []]);
});

test('a view refuses a company, sales person or segment of another property', function (string $filter, Closure $foreign) {
    $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => 'all']), ['filter' => [$filter => (string) $foreign()->id]])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'A company, sales person or segment on screen is no longer in use. Pick them again first.']);

    expect(ReservationView::query()->count())->toBe(0);
})->with([
    'company' => ['company', fn () => Company::factory()->create()],
    'sales person' => ['sales_person', fn () => User::factory()->create()],
    'segment' => ['segment', fn () => MarketSegment::factory()->create()],
]);

test('a source alone makes a built-in view changed, and a reset removes it', function () {
    $phone = BookingSource::factory()->create(['property_id' => $this->property->id]);
    $index = route('reservations.index', ['property' => $this->property->code]);
    $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => 'all']), ['filter' => ['source' => (string) $phone->id]]);

    $this->actingAs($this->owner)->get($index)->assertInertia(fn (Assert $page) => $page->where('openView.isChanged', true));
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'reset', ['viewKey' => 'all']));

    expect(ReservationView::query()->sole()->bookingSources()->count())->toBe(0);
});

test('a reset is refused for a custom or unchanged view, when the default name is taken, and without settings.manage', function () {
    $custom = ReservationView::factory()->for($this->property)->create(['name' => 'VIP']);
    $viewer = User::factory()->for($this->property)->withPermissions(['reservations.view'])->create();
    $changed = ['type' => 'error', 'message' => 'The views changed. Reload the page and try again.'];

    $this->actingAs($viewer)->post(viewUrl($this->property, 'reset', ['viewKey' => 'diet']))->assertForbidden();
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'reset', ['viewKey' => (string) $custom->id]))->assertInertiaFlash('toast', $changed);
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'reset', ['viewKey' => 'diet']))->assertInertiaFlash('toast', $changed);

    $this->actingAs($this->owner)->put(viewUrl($this->property, 'update', ['viewKey' => 'diet']), ['name' => 'Kitchen']);
    $custom->update(['name' => 'diet']);
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'reset', ['viewKey' => 'diet']))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Another view is named Diet. Rename it first.']);

    expect(Activity::query()->where('event', 'reservation_view.reset')->count())->toBe(0);
});

test('changing a tab that is not open keeps the page', function () {
    $custom = ReservationView::factory()->for($this->property)->create(['name' => 'VIP']);
    $page = route('reservations.index', ['property' => $this->property->code, 'filter' => ['tab' => 'diet', 'search' => 'Lim']]);
    $this->actingAs($this->owner)->from($page);

    $this->put(viewUrl($this->property, 'update', ['viewKey' => 'arrivals']), ['name' => 'Coming', 'open' => 'diet'])->assertRedirect($page);
    $this->from($page)->post(viewUrl($this->property, 'reset', ['viewKey' => 'arrivals']), ['open' => 'diet'])->assertRedirect($page);
    $this->from($page)->post(viewUrl($this->property, 'hide', ['viewKey' => 'arrivals']), ['open' => 'diet'])->assertRedirect($page);
    $this->from($page)->delete(viewUrl($this->property, 'destroy', ['viewKey' => (string) $custom->id]), ['open' => 'diet'])->assertRedirect($page);
    $this->from($page)->post(viewUrl($this->property, 'hide', ['viewKey' => 'diet']), ['open' => 'diet'])
        ->assertRedirect(route('reservations.index', ['property' => $this->property->code]));
});

test('the list opens the first visible tab while All is hidden', function () {
    $index = route('reservations.index', ['property' => $this->property->code]);
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'hide', ['viewKey' => 'all']))->assertRedirect($index);

    $this->actingAs($this->owner)->get($index)->assertInertia(fn (Assert $page) => $page->where('openView.key', 'arrivals')->where('filters.tab', 'arrivals'));
});

test('a screen with only an end date cannot be saved, except on a movement view, which has its own date', function () {
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'Until', 'icon' => 'star', 'filter' => ['stay' => '_2026-10-20']])
        ->assertSessionHasErrors('start_from');

    expect(ReservationView::query()->count())->toBe(0);

    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'In', 'icon' => 'star', 'filter' => ['tab' => 'arrivals', 'stay' => '_2026-10-20']])
        ->assertSessionHasNoErrors();

    expect(ReservationView::query()->sole()->date_offset_days)->toBe(0);
});

test('a new view takes only sources of the property', function () {
    $own = BookingSource::factory()->create(['property_id' => $this->property->id]);
    $other = BookingSource::factory()->create();

    foreach ([$other->id, 999999999, "{$own->id},{$other->id}"] as $source) {
        $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'Source', 'icon' => 'star', 'filter' => ['source' => (string) $source]])
            ->assertSessionHasErrors('start_from');
    }

    expect(ReservationView::query()->count())->toBe(0);
});

test('a view keeps its grouping, a copy takes it, the URL replaces it for the visit, and a reset removes it', function () {
    $index = fn (array $query = []): string => route('reservations.index', ['property' => $this->property->code, 'filter' => ['tab' => 'diet'], ...$query]);

    $this->actingAs($this->owner)->put(viewUrl($this->property, 'screen', ['viewKey' => 'diet']), ['filter' => ['tab' => 'diet'], 'group_by' => 'source'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Diet saved.']);
    $this->actingAs($this->owner)->post(viewUrl($this->property, 'store'), ['name' => 'Copy', 'icon' => 'star', 'filter' => ['tab' => 'diet']])
        ->assertSessionHasNoErrors();

    expect(ReservationView::query()->pluck('group_by')->all())->toBe([ReservationGrouping::Source, ReservationGrouping::Source]);

    $this->get($index())->assertInertia(fn (Assert $page) => $page->where('groupBy', 'source')->where('openView.groupBy', 'source')->where('openView.isChanged', true));
    $this->get($index(['group_by' => 'none']))->assertInertia(fn (Assert $page) => $page->where('groupBy', 'none')->where('openView.groupBy', 'source'));
    $this->get($index(['group_by' => 'nope']))->assertInertia(fn (Assert $page) => $page->where('groupBy', 'source'));

    $this->post(viewUrl($this->property, 'reset', ['viewKey' => 'diet']));
    $this->get($index())->assertInertia(fn (Assert $page) => $page->where('groupBy', 'none')->where('openView.isChanged', false));

    $this->put(viewUrl($this->property, 'screen', ['viewKey' => (string) ReservationView::query()->where('name', 'Copy')->sole()->id]), ['group_by' => 'none']);

    expect(ReservationView::query()->where('name', 'Copy')->sole()->group_by)->toBe(ReservationGrouping::None);
});
