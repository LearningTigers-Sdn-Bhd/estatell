<?php

use App\Data\Reports\HousekeepingItemRow;
use App\Data\Reports\ReportFilters;
use App\Enums\ChargingUnit;
use App\Features\ExtraBeds;
use App\Models\ChargeItem;
use App\Models\ExtraBed;
use App\Models\UnitExtraBed;
use App\Models\User;
use App\Services\Reports\HousekeepingItemsReport;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/ExtraBedSetup.php';

/**
 * @param  array<string, mixed>  $setup
 * @param  list<string>  $permissions
 */
function extraBedStaff(array $setup, array $permissions): User
{
    return User::factory()->for($setup['property'])->withPermissions($permissions)->create();
}

/**
 * @param  array<string, mixed>  $setup
 */
function unitExtraBedUrl(array $setup, string $action = 'store', ?UnitExtraBed $bed = null): string
{
    return route("reservations.units.extra-beds.{$action}", array_filter([
        'property' => $setup['property']->code, 'reservation' => $setup['reservation']->id, 'unit' => $setup['units'][0]->id, 'extraBed' => $bed?->id,
    ]));
}

$typeForm = fn (array $values = []): array => ['name' => 'Extra bed', 'quantity' => 3, 'default_amount' => '60.00', 'active' => true, 'tax_ids' => [], ...$values];

test('a type is added with its own nightly charge item, which Charge items does not list', function () use ($typeForm) {
    $setup = extraBedSetup();
    $user = extraBedStaff($setup, ['settings.manage']);

    $this->actingAs($user)->post(route('settings.extra-beds.store', $setup['property']), $typeForm())->assertSessionHasNoErrors()->assertRedirect(route('settings.extra-beds.index', $setup['property']));

    $type = ExtraBed::query()->where('name', 'Extra bed')->sole();
    expect($type->quantity)->toBe(3)
        ->and($type->chargeItem->charging_unit)->toBe(ChargingUnit::PerNight)
        ->and($type->chargeItem->default_amount)->toBe('60.00');

    $this->get(route('settings.extra-beds.index', $setup['property']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/extra-beds/index')->has('extraBeds', 2)->where('navigation.active', 'products'));
    $this->get(route('settings.charge-items.index', $setup['property']))->assertOk()
        ->assertDontSee('"name":"Mattress"', false);
});

test('a name used by a charge item is refused with what to do', function () use ($typeForm) {
    $setup = extraBedSetup();
    ChargeItem::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Extra Bed']);

    $this->actingAs(extraBedStaff($setup, ['settings.manage']))
        ->post(route('settings.extra-beds.store', $setup['property']), $typeForm())
        ->assertSessionHasErrors(['name' => 'A charge item already uses this name. Rename it in Charge items first, or choose another name.']);
});

test('the count cannot go below what is assigned, and an empty price makes it free', function () use ($typeForm) {
    $setup = extraBedSetup(units: 2);
    giveExtraBed($setup);
    giveExtraBed($setup, $setup['units'][1], '2026-10-16', '2026-10-17');
    $this->actingAs(extraBedStaff($setup, ['settings.manage']));
    $url = route('settings.extra-beds.update', [$setup['property'], $setup['type']]);

    $this->put($url, $typeForm(['name' => 'Mattress', 'quantity' => 1]))->assertSessionHasErrors(['quantity' => '2 are assigned on the night of 16 Oct 2026. Free some first.']);
    expect($setup['type']->fresh()->quantity)->toBe(3);

    $this->put($url, $typeForm(['name' => 'Mattress', 'quantity' => 2, 'default_amount' => '']))->assertSessionHasNoErrors();
    expect($setup['type']->fresh()->quantity)->toBe(2)
        ->and($setup['type']->chargeItem->fresh()->default_amount)->toBeNull();
});

test('staff add, change and remove a bed on the reservation', function () {
    $setup = extraBedSetup();
    $this->actingAs(extraBedStaff($setup, ['reservations.view', 'reservations.manage']));

    $this->post(unitExtraBedUrl($setup), ['extra_bed_id' => $setup['type']->id, 'starts_on' => '2026-10-15', 'ends_on' => '2026-10-18', 'unit_amount' => '50.00', 'sleeper' => 'adult'])
        ->assertSessionHasNoErrors();
    $bed = UnitExtraBed::query()->sole();
    expect($setup['units'][0]->fresh()->adults)->toBe(2);

    $this->get(route('reservations.add-ons', [$setup['property'], $setup['reservation']]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('extraBeds.beds.0.name', 'Mattress')
            ->where('extraBeds.beds.0.nights', 3)
            ->where('extraBeds.options.0.free', ['2026-10-15' => 2, '2026-10-16' => 2, '2026-10-17' => 2])
            ->where('extraBeds.units.0.guests', [])
            ->where('addOns.0.isExtraBed', true));

    $this->put(unitExtraBedUrl($setup, 'update', $bed), ['starts_on' => '2026-10-15', 'ends_on' => '2026-10-16', 'unit_amount' => '', 'sleeper' => 'none'])->assertSessionHasNoErrors();
    expect($bed->fresh()->ends_on->toDateString())->toBe('2026-10-16')
        ->and($bed->fresh()->unit_amount)->toBe('0.00');

    $this->delete(unitExtraBedUrl($setup, 'destroy', $bed))->assertInertiaFlash('toast.message', 'Extra bed removed.');
    expect(UnitExtraBed::query()->count())->toBe(0);
});

test('a full night comes back on the type field', function () {
    $setup = extraBedSetup(quantity: 0);

    $this->actingAs(extraBedStaff($setup, ['reservations.view', 'reservations.manage']))
        ->post(unitExtraBedUrl($setup), ['extra_bed_id' => $setup['type']->id, 'starts_on' => '2026-10-16', 'ends_on' => '2026-10-18', 'sleeper' => 'none'])
        ->assertSessionHasErrors(['extra_bed_id' => 'None is free on the night of 16 Oct 2026.']);
});

test('the tracking page shows what is free each night and who has the beds', function () {
    $setup = extraBedSetup();
    giveExtraBed($setup, from: '2026-10-15', to: '2026-10-16');

    $this->actingAs(extraBedStaff($setup, ['front-desk.view']))
        ->get(route('front-desk.extra-beds', $setup['property']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('front-desk/extra-beds')
            ->where('from', '2026-10-14')
            ->has('nights', 14)
            ->where('stock.0.free', [3, 2, ...array_fill(0, 12, 3)])
            ->where('assignments.0.reference', $setup['reservation']->reference)
            ->where('assignments.0.guest', null));
});

test('the routes need their permission, the feature and the same property', function () use ($typeForm) {
    $setup = extraBedSetup();
    $bed = giveExtraBed($setup);
    $other = extraBedSetup();
    $otherBed = giveExtraBed($other);
    $urls = [route('settings.extra-beds.index', $setup['property']), route('front-desk.extra-beds', $setup['property'])];

    $this->actingAs(extraBedStaff($setup, ['reservations.view']));
    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->delete(unitExtraBedUrl($setup, 'destroy', $bed))->assertForbidden();

    $this->actingAs(extraBedStaff($setup, ['settings.manage', 'front-desk.view', 'reservations.view', 'reservations.manage']));
    $this->get(route('front-desk.extra-beds', $other['property']))->assertNotFound();
    $this->put(route('settings.extra-beds.update', [$setup['property'], $other['type']]), $typeForm())->assertNotFound();
    $this->delete(unitExtraBedUrl($setup, 'destroy', $otherBed))->assertNotFound();

    Feature::for($setup['property'])->deactivate(ExtraBeds::class);
    foreach ($urls as $url) {
        $this->get($url)->assertNotFound();
    }
    $this->delete(unitExtraBedUrl($setup, 'destroy', $bed))->assertNotFound();
    $this->get(route('reservations.add-ons', [$setup['property'], $setup['reservation']]))
        ->assertInertia(fn (Assert $page) => $page->where('extraBeds.beds.0.canChange', false)->where('extraBeds.options', []));
});

test('housekeeping sees a free bed to set up and to remove', function () {
    $setup = extraBedSetup();
    giveExtraBed($setup, from: '2026-10-16', to: '2026-10-17', amount: '0');
    $on = fn (string $date): array => array_map(fn (HousekeepingItemRow $row): array => [$row->item, $row->quantity, $row->action],
        app(HousekeepingItemsReport::class)->rows($setup['property'], new ReportFilters(from: $date, to: $date)));

    expect($on('2026-10-15'))->toBe([])
        ->and($on('2026-10-16'))->toBe([['Mattress', 1, 'Set up']])
        ->and($on('2026-10-17'))->toBe([['Mattress', 1, 'Remove']]);
});
