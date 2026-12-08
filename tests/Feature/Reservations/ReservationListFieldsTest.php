<?php

use App\Enums\DefaultRoleEnum;
use App\Enums\RemarkKind;
use App\Enums\ReportKey;
use App\Models\Company;
use App\Models\MarketSegment;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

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
