<?php

use App\Actions\Reservations\SaveUnitRemarks;
use App\Enums\DefaultRoleEnum;
use App\Enums\RemarkKind;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Models\ReservationUnitRemark;
use App\Models\User;
use App\Services\Reservations\UnitRemarks;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/**
 * @return array{user: User, reservation: Reservation, units: list<ReservationUnit>}
 */
function unitRemarksSetup(DefaultRoleEnum $role = DefaultRoleEnum::FrontDesk): array
{
    $user = User::factory()->withRole($role)->create();
    PropertySetting::factory()->for($user->property)->create();
    $reservation = Reservation::factory()->create(['property_id' => $user->property_id]);
    $units = array_values(ReservationUnit::factory()->for($reservation)->withNights()->count(2)->create()->all());

    return ['user' => $user, 'reservation' => $reservation, 'units' => $units];
}

/**
 * @param  array<string, mixed>  $setup
 */
function unitRemarksUrl(array $setup, int $unit = 0): string
{
    return route('reservations.units.remarks.update', ['property' => $setup['reservation']->property->code, 'reservation' => $setup['reservation']->id, 'unit' => $setup['units'][$unit]->id]);
}

test('saving replaces the notes and remarks of one unit and logs only what changed', function () {
    $setup = unitRemarksSetup();
    [$unit, $sibling] = $setup['units'];
    ReservationUnitRemark::factory()->for($unit, 'unit')->create(['kind' => RemarkKind::Payment, 'body' => 'Collect TTx']);
    ReservationUnitRemark::factory()->for($sibling, 'unit')->create(['kind' => RemarkKind::Dietary, 'body' => 'Vegan']);
    ReservationRemark::factory()->for($setup['reservation'])->create(['kind' => RemarkKind::Dietary, 'body' => 'Group: no pork']);

    app(SaveUnitRemarks::class)($setup['user'], $unit, ' Late arrival ', ['dietary' => 'Allergic to prawn']);

    expect($unit->notes)->toBe('Late arrival')
        ->and($unit->remarks()->pluck('body', 'kind')->all())->toBe(['dietary' => 'Allergic to prawn'])
        ->and($sibling->fresh()->notes)->toBeNull()
        ->and($sibling->remarks()->sole()->body)->toBe('Vegan')
        ->and($setup['reservation']->remarks()->sole()->body)->toBe('Group: no pork')
        ->and(Activity::query()->where('event', 'reservation.unit_remarks_updated')->sole()->properties->all())->toBe([
            'property_id' => $unit->property_id, 'reservation_unit_id' => $unit->id, 'kinds' => ['notes', 'dietary', 'payment'],
        ]);

    app(SaveUnitRemarks::class)($setup['user'], $unit, 'Late arrival', ['dietary' => 'Allergic to prawn']);

    expect(Activity::query()->where('event', 'reservation.unit_remarks_updated')->count())->toBe(1);
});

test('staff save the notes of a room and see them on that room only', function () {
    $setup = unitRemarksSetup();
    $show = fn (int $unit): string => route('reservations.show', ['property' => $setup['reservation']->property->code, 'reservation' => $setup['reservation']->id, 'unit' => $setup['units'][$unit]->id]);

    $this->actingAs($setup['user'])->put(unitRemarksUrl($setup), ['notes' => str_repeat('x', 2001), 'remarks' => ['package' => str_repeat('x', 501)]])
        ->assertSessionHasErrors(['notes', 'remarks.package']);

    $this->put(unitRemarksUrl($setup), ['notes' => 'Honeymoon', 'remarks' => ['housekeeping' => 'Swan towel']])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Room notes saved.');

    $this->get($show(0))->assertInertia(fn (Assert $page) => $page
        ->where('unit.notes', 'Honeymoon')
        ->where('unit.canEditRemarks', true)
        ->where('unit.remarks', [['kind' => 'housekeeping', 'label' => 'Housekeeping remarks', 'body' => 'Swan towel']]));
    $this->get($show(1))->assertInertia(fn (Assert $page) => $page->where('unit.notes', null)->where('unit.remarks', []));
    // The All view of a group edits the same notes from its row.
    $this->get(route('reservations.show', ['property' => $setup['reservation']->property->code, 'reservation' => $setup['reservation']->id]))->assertInertia(fn (Assert $page) => $page
        ->where('unitRows.0.ownNotes', 'Honeymoon')
        ->where('unitRows.0.remarks', [['kind' => 'housekeeping', 'label' => 'Housekeeping remarks', 'body' => 'Swan towel']])
        ->where('unitRows.1.ownNotes', null));
    $this->get(route('reservations.activity', ['property' => $setup['reservation']->property->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('activity.data', fn ($entries) => collect($entries)->pluck('text')->contains('Room notes updated: Notes, Housekeeping remarks')));
});

test('room notes need reservations.manage, the same property and the same reservation', function () {
    $setup = unitRemarksSetup(DefaultRoleEnum::Finance);
    $owner = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $manager = User::factory()->for($setup['reservation']->property)->withRole(DefaultRoleEnum::Owner)->create();
    $elsewhere = ReservationUnit::factory()->for(Reservation::factory()->create(['property_id' => $setup['reservation']->property_id]))->create();
    $params = ['property' => $setup['reservation']->property->code, 'reservation' => $setup['reservation']->id, 'unit' => $setup['units'][0]->id];

    $this->actingAs($setup['user'])->put(unitRemarksUrl($setup), ['notes' => 'x'])->assertForbidden();
    $this->actingAs($owner)->put(route('reservations.units.remarks.update', [...$params, 'property' => $owner->property->code]), ['notes' => 'x'])->assertNotFound();
    $this->actingAs($manager)->put(route('reservations.units.remarks.update', [...$params, 'unit' => $elsewhere->id]), ['notes' => 'x'])->assertNotFound();

    expect(ReservationUnit::query()->whereNotNull('notes')->exists())->toBeFalse();
});

test('a team reads the remark of the booking, then the room\'s own', function () {
    $setup = unitRemarksSetup();
    [$unit, $sibling] = $setup['units'];
    ReservationRemark::factory()->for($setup['reservation'])->create(['kind' => RemarkKind::Dietary, 'body' => 'No pork']);
    ReservationUnitRemark::factory()->for($unit, 'unit')->create(['kind' => RemarkKind::Dietary, 'body' => 'Allergic to prawn']);
    ReservationUnitRemark::factory()->for($unit, 'unit')->create(['kind' => RemarkKind::Payment, 'body' => 'Collect TTx']);
    $text = fn (ReservationUnit $one): ?string => app(UnitRemarks::class)->text($setup['reservation'], [$one], RemarkKind::Dietary);

    expect($text($unit))->toBe('No pork · Allergic to prawn')
        ->and($text($sibling))->toBe('No pork')
        ->and(app(UnitRemarks::class)->text($setup['reservation'], [$sibling], RemarkKind::Payment))->toBeNull();
});

test('the Remarks filter finds a booking by the remark of one room', function () {
    $setup = unitRemarksSetup();
    Reservation::factory()->has(ReservationUnit::factory(), 'units')->create(['property_id' => $setup['reservation']->property_id]);
    ReservationUnitRemark::factory()->for($setup['units'][1], 'unit')->create(['kind' => RemarkKind::Dietary, 'body' => 'Vegan']);

    $this->actingAs($setup['user'])
        ->get(route('reservations.index', ['property' => $setup['reservation']->property->code, 'tab' => 'all', 'filter' => ['remark' => 'dietary']]))
        ->assertInertia(fn (Assert $page) => $page->has('reservations.data', 1)
            ->where('reservations.data.0.id', $setup['reservation']->id)
            ->where('reservations.data.0.dietary', 'Vegan'));
});
