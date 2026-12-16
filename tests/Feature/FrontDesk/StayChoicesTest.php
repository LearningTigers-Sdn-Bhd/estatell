<?php

use App\Enums\FacilityBookingStatus;
use App\Enums\PermissionEnum;
use App\Models\Facility;
use App\Models\Folio;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/StayChangeSetup.php';

/**
 * Save Change dates for the first unit with the staff choices.
 *
 * @param  list<array<string, mixed>>  $choices
 */
function saveStayChoices(object $test, array $setup, string $arrival, string $departure, array $choices, ?User $user = null)
{
    return $test->actingAs($user ?? $setup['owner'])
        ->put(route('reservations.units.dates', ['property' => $setup['property'], 'reservation' => $setup['reservation'], 'unit' => $setup['units'][0]]), [
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'stay_choices' => $choices,
        ]);
}

/**
 * A Night walk booked full on `$date` by another reservation.
 */
function fullNightWalk(array $setup, string $date): Facility
{
    $walk = Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Night walk']);
    $other = Reservation::factory()->create(['property_id' => $setup['property']->id]);
    ReservationUnit::factory()->for($other)->create(['arrival_date' => $date, 'departure_date' => date('Y-m-d', strtotime($date.' +1 day'))]);
    followStayBook($setup['owner'], $other, $walk, Folio::factory()->master()->create(['property_id' => $setup['property']->id, 'reservation_id' => $other->id]), $date);

    return $walk;
}

test('staff can move, keep or cancel each activity and move an add-on to a date they pick', function () {
    $setup = followStaySetup();
    $moved = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');
    $kept = followStayBook($setup['owner'], $setup['reservation'], Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Night walk']), $setup['unitFolio'], '2026-10-16');
    $cancelled = followStayBook($setup['owner'], $setup['reservation'], Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Spa']), $setup['unitFolio'], '2026-10-17');
    $cake = followStayAddOn($setup['units'][0], 'Birthday cake', '2026-10-17');

    saveStayChoices($this, $setup, '2026-10-18', '2026-10-21', [
        ['kind' => 'activity', 'id' => $moved->id, 'outcome' => 'move', 'date' => '2026-10-22'],
        ['kind' => 'activity', 'id' => $kept->id, 'outcome' => 'keep'],
        ['kind' => 'activity', 'id' => $cancelled->id, 'outcome' => 'cancel'],
        ['kind' => 'add_on', 'id' => $cake->id, 'outcome' => 'move', 'date' => '2026-10-19'],
    ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Dates changed. 4 activities and add-ons set as you chose.');

    expect($moved->fresh()->booking_date->toDateString())->toBe('2026-10-22')
        ->and($kept->fresh()->booking_date->toDateString())->toBe('2026-10-16')
        ->and($cancelled->fresh()->status)->toBe(FacilityBookingStatus::Cancelled)
        ->and($cake->fresh()->service_date->toDateString())->toBe('2026-10-19')
        ->and(Activity::query()->where('event', 'facility_bookings.cancelled')->sole()->properties['reason'])->toBe('staff_choice')
        ->and(Activity::query()->where('event', 'facility_bookings.moved')->sole()->properties['bookings'][0]['chosen'])->toBeTrue();
});

test('an activity moved to a full date is refused by name and nothing is saved, unless staff overbook', function () {
    $setup = followStaySetup();
    fullNightWalk($setup, '2026-10-20');
    $walk = Facility::query()->where('name', 'Night walk')->sole();
    $booking = followStayBook($setup['owner'], $setup['reservation'], $walk, $setup['unitFolio'], '2026-10-16');
    $choice = ['kind' => 'activity', 'id' => $booking->id, 'outcome' => 'move', 'date' => '2026-10-20'];

    saveStayChoices($this, $setup, '2026-10-18', '2026-10-21', [$choice])
        ->assertSessionHasErrors(['stay_choices.activity_'.$booking->id => 'Night walk · 16 Oct is full on 20 Oct. Tick Overbook to book it anyway.']);

    expect($setup['units'][0]->fresh()->arrival_date->toDateString())->toBe('2026-10-15')
        ->and($booking->fresh()->booking_date->toDateString())->toBe('2026-10-16');

    saveStayChoices($this, $setup, '2026-10-18', '2026-10-21', [[...$choice, 'overbook' => true]])->assertSessionHasNoErrors();

    expect($booking->fresh()->booking_date->toDateString())->toBe('2026-10-20');
});

test('an add-on date outside the new stay, or a choice for something the change no longer touches, is refused', function () {
    $setup = followStaySetup();
    $cake = followStayAddOn($setup['units'][0], 'Birthday cake', '2026-10-17');

    saveStayChoices($this, $setup, '2026-10-18', '2026-10-21', [['kind' => 'add_on', 'id' => $cake->id, 'outcome' => 'move', 'date' => '2026-10-23']])
        ->assertSessionHasErrors(['stay_choices.add_on_'.$cake->id => 'Birthday cake · 17 Oct must be on a date from 18 Oct to 21 Oct.']);

    saveStayChoices($this, $setup, '2026-10-18', '2026-10-21', [['kind' => 'activity', 'id' => 999999, 'outcome' => 'keep']])
        ->assertSessionHasErrors(['stay_choices' => 'Activities or add-ons changed since this form opened. Close it and try again.']);

    expect($setup['units'][0]->fresh()->arrival_date->toDateString())->toBe('2026-10-15')
        ->and($cake->fresh()->service_date->toDateString())->toBe('2026-10-17');
});

test('activity choices of a user who may not book activities are ignored, so the suggestion applies', function () {
    $setup = followStaySetup();
    $booking = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');
    $clerk = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::ReservationsView, PermissionEnum::ReservationsManage])->create();

    saveStayChoices($this, $setup, '2026-10-18', '2026-10-21', [['kind' => 'activity', 'id' => $booking->id, 'outcome' => 'cancel']], $clerk)
        ->assertSessionHasNoErrors();

    expect($booking->fresh()->status)->toBe(FacilityBookingStatus::Confirmed)
        ->and($booking->fresh()->booking_date->toDateString())->toBe('2026-10-19');
});

test('a group date change applies each choice once, and a refused choice saves no unit', function () {
    $setup = followStaySetup(units: 2);
    $booking = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['master'], '2026-10-16');
    $cake = followStayAddOn($setup['units'][1], 'Birthday cake', '2026-10-17');
    $url = route('reservations.dates', ['property' => $setup['property'], 'reservation' => $setup['reservation']]);
    $body = ['unit_ids' => [$setup['units'][0]->id, $setup['units'][1]->id], 'arrival_date' => '2026-10-18', 'departure_date' => '2026-10-21'];

    $this->actingAs($setup['owner'])->put($url, [...$body, 'stay_choices' => [['kind' => 'add_on', 'id' => $cake->id, 'outcome' => 'move', 'date' => '2026-10-25']]])
        ->assertSessionHasErrors('stay_choices.add_on_'.$cake->id);

    expect($setup['units'][0]->fresh()->arrival_date->toDateString())->toBe('2026-10-15');

    $this->actingAs($setup['owner'])->put($url, [...$body, 'stay_choices' => [
        ['kind' => 'activity', 'id' => $booking->id, 'outcome' => 'move', 'date' => '2026-10-20'],
        ['kind' => 'add_on', 'id' => $cake->id, 'outcome' => 'keep'],
    ]])->assertSessionHasErrors('stay_choices.add_on_'.$cake->id);

    $this->actingAs($setup['owner'])->put($url, [...$body, 'stay_choices' => [
        ['kind' => 'activity', 'id' => $booking->id, 'outcome' => 'move', 'date' => '2026-10-20'],
        ['kind' => 'add_on', 'id' => $cake->id, 'outcome' => 'move', 'date' => '2026-10-18'],
    ]])->assertSessionHasNoErrors();

    expect($booking->fresh()->booking_date->toDateString())->toBe('2026-10-20')
        ->and($cake->fresh()->service_date->toDateString())->toBe('2026-10-18');
});
