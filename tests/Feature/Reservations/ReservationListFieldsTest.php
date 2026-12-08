<?php

use App\Enums\DefaultRoleEnum;
use App\Enums\RemarkKind;
use App\Enums\ReportKey;
use App\Models\Company;
use App\Models\MarketSegment;
use App\Models\MealPeriod;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RatePlanInclusion;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Models\ReservationView;
use App\Models\ReservationViewColumn;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * @return array{0: User, 1: Property}
 */
function fieldsUser(DefaultRoleEnum $role = DefaultRoleEnum::Owner): array
{
    $user = User::factory()->withRole($role)->create();

    if (! PropertySetting::query()->where('property_id', $user->property_id)->exists()) {
        PropertySetting::factory()->for($user->property)->create();
    }

    return [$user, $user->property];
}

/**
 * @param  list<string>  $hidden
 * @return array{orientation: string, columns: list<array{key: string, visible: bool}>}
 */
function fieldsPayload(array $hidden): array
{
    return [
        'orientation' => 'portrait',
        'columns' => array_map(
            fn ($column): array => ['key' => $column->key, 'visible' => $column->defaultVisible && ! in_array($column->key, $hidden, true)],
            ReportKey::Reservations->columns(),
        ),
    ];
}

test('the list sends the fields layout, and only settings.manage may edit it', function (DefaultRoleEnum $role, bool $canEdit) {
    [$user, $property] = fieldsUser($role);

    $this->actingAs($user)->get(route('reservations.index', $property->code))->assertInertia(fn (Assert $page) => $page
        ->where('canEditLayout', $canEdit)
        ->where('layout.columns.0.key', 'reference')
        ->where('layout.columns.10.key', 'billed')
        ->where('layout.columns.10.visible', false));
})->with([
    [DefaultRoleEnum::Owner, true],
    [DefaultRoleEnum::FrontDesk, false],
]);

test('a saved layout is what the list shows, and front desk cannot save one', function () {
    [$owner, $property] = fieldsUser();
    [$front] = fieldsUser(DefaultRoleEnum::FrontDesk);
    $url = "/p/{$property->code}/reports/reservations/layout";

    $this->actingAs($front)->put("/p/{$front->property->code}/reports/reservations/layout", fieldsPayload(['source']))->assertForbidden();
    $this->actingAs($owner)->put($url, fieldsPayload(['source']))->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($owner)->get(route('reservations.index', $property->code))->assertInertia(function (Assert $page): void {
        $source = collect($page->toArray()['props']['layout']['columns'])->firstWhere('key', 'source');

        expect($source['visible'])->toBeFalse();
    });
});

/**
 * @return array{orientation: string, visible: list<string>} The fields the list shows on a tab.
 */
function shownFields(User $user, Property $property, string $tab): array
{
    $layout = [];
    test()->actingAs($user)->get(route('reservations.index', ['property' => $property->code, 'filter' => ['tab' => $tab]]))
        ->assertInertia(function (Assert $page) use (&$layout): void {
            $layout = $page->toArray()['props']['layout'];
        });

    return ['orientation' => $layout['orientation'], 'visible' => collect($layout['columns'])->where('visible', true)->pluck('key')->values()->all()];
}

function fieldsUrl(Property $property, string $key): string
{
    return route('reservations.views.fields.update', ['property' => $property->code, 'viewKey' => $key]);
}

test('a view keeps its own fields, and the others follow the property fields of All', function () {
    [$owner, $property] = fieldsUser();

    $this->actingAs($owner)->put(fieldsUrl($property, 'diet'), [...fieldsPayload(['total', 'paid']), 'orientation' => 'landscape'])->assertSessionHasNoErrors();
    $this->actingAs($owner)->put(fieldsUrl($property, 'all'), fieldsPayload(['source']))->assertSessionHasNoErrors();

    $diet = shownFields($owner, $property, 'diet');
    $arrivals = shownFields($owner, $property, 'arrivals');

    expect($diet['orientation'])->toBe('landscape')
        ->and($diet['visible'])->toContain('source')->not->toContain('total')
        ->and($arrivals)->toBe(shownFields($owner, $property, 'all'))
        ->and($arrivals['visible'])->toContain('total')->not->toContain('source')
        ->and(ReservationView::query()->pluck('builtin_key')->map->value->all())->toBe(['diet'])
        ->and(Activity::query()->where('event', 'reservation_view.fields_updated')->count())->toBe(1);
});

test('resetting the fields of a view makes it follow the property again', function () {
    [$owner, $property] = fieldsUser();
    $this->actingAs($owner)->put(fieldsUrl($property, 'all'), fieldsPayload(['source']));
    $this->actingAs($owner)->put(fieldsUrl($property, 'diet'), fieldsPayload(['total']));

    $this->actingAs($owner)->delete(fieldsUrl($property, 'diet'))->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Fields reset.']);

    expect(shownFields($owner, $property, 'diet'))->toBe(shownFields($owner, $property, 'all'))
        ->and(ReservationViewColumn::query()->count())->toBe(0);

    $this->actingAs($owner)->delete(fieldsUrl($property, 'all'));

    expect(shownFields($owner, $property, 'diet')['visible'])->toContain('source');
});

test('a new view copies the own fields of the view it starts from', function () {
    [$owner, $property] = fieldsUser();
    $this->actingAs($owner)->put(fieldsUrl($property, 'diet'), [...fieldsPayload(['total']), 'orientation' => 'landscape']);

    foreach (['Kitchen' => 'diet', 'Plain' => 'arrivals'] as $name => $tab) {
        $this->actingAs($owner)->post(route('reservations.views.store', $property->code), ['name' => $name, 'icon' => 'star', 'filter' => ['tab' => $tab]])->assertSessionHasNoErrors();
    }

    $kitchen = ReservationView::query()->where('name', 'Kitchen')->sole();
    $plain = ReservationView::query()->where('name', 'Plain')->sole();

    expect(shownFields($owner, $property, (string) $kitchen->id))->toBe(shownFields($owner, $property, 'diet'))
        ->and($plain->orientation)->toBeNull()
        ->and($plain->columns()->count())->toBe(0);
});

test('view fields need settings.manage, a view of the property and the columns of the list', function () {
    [$owner, $property] = fieldsUser();
    $viewer = User::factory()->for($property)->withPermissions(['reservations.view'])->create();
    $other = ReservationView::factory()->create();

    $this->actingAs($viewer)->put(fieldsUrl($property, 'diet'), fieldsPayload([]))->assertForbidden();
    $this->actingAs($viewer)->post(route('reservations.export.preview', $property->code), fieldsPayload([]))->assertForbidden();
    $this->actingAs($owner)->put(fieldsUrl($property, (string) $other->id), fieldsPayload([]))->assertNotFound();
    $this->actingAs($owner)->put(fieldsUrl($property, 'diet'), ['orientation' => 'portrait', 'columns' => [['key' => 'nonsense', 'visible' => true]]])->assertSessionHasErrors('columns');

    expect(ReservationView::query()->where('property_id', $property->id)->count())->toBe(0);
});

test('each list item carries the fields the property can show', function () {
    [$user, $property] = fieldsUser();
    $reservation = Reservation::factory()->create([
        'property_id' => $property->id,
        'company_id' => Company::factory()->create(['property_id' => $property->id, 'name' => 'Tan Travel'])->id,
        'market_segment_id' => MarketSegment::factory()->create(['property_id' => $property->id, 'name' => 'Leisure'])->id,
        'sales_person_id' => $user->id,
    ]);
    ReservationUnit::factory()->for($reservation)->withNights()->create(['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15']);
    ReservationRemark::factory()->for($reservation)->create(['kind' => RemarkKind::Housekeeping, 'body' => 'Extra towels']);
    ReservationRemark::factory()->for($reservation)->create(['kind' => RemarkKind::Payment, 'body' => '']);

    $this->actingAs($user)->get(route('reservations.index', $property->code))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.company', 'Tan Travel')
        ->where('reservations.data.0.marketSegment', 'Leisure')
        ->where('reservations.data.0.salesPerson', $user->name)
        ->where('reservations.data.0.housekeepingRemarks', 'Extra towels')
        ->where('reservations.data.0.paymentRemarks', null)
        ->where('reservations.data.0.dietary', null));
});

test('a list item names each meal of its units once, in meal time order', function () {
    [$user, $property] = fieldsUser();
    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $dinner = MealPeriod::factory()->for($property)->create(['name' => 'Dinner', 'starts_at' => '19:00', 'ends_at' => '22:00']);
    $breakfast = MealPeriod::factory()->for($property)->create(['name' => 'Breakfast', 'starts_at' => '07:00', 'ends_at' => '10:00']);
    foreach ([[$dinner], [$dinner, $breakfast]] as $meals) {
        $unit = ReservationUnit::factory()->for($reservation)->withNights()->create(['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15']);
        foreach ($meals as $meal) {
            RatePlanInclusion::factory()->for($unit->ratePlan)->create(['meal_period_id' => $meal->id]);
        }
    }

    $this->actingAs($user)->get(route('reservations.index', $property->code))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.meals', ['Breakfast', 'Dinner']));
});
