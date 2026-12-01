<?php

use App\Enums\PermissionEnum;
use App\Enums\UnitStatus;
use App\Models\ReservationUnit;
use App\Models\TransportCrewMember;
use App\Models\TransportVehicle;
use App\Models\UnitTransportLeg;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TransferHelpers.php';

/**
 * The fixture with three transfers in on 20 Oct (09:40, 10:05 and 10:20), a 10-seat van and a driver.
 *
 * @return array<string, mixed>
 */
function transferRunFixture(): array
{
    $fixture = transferFixture();
    $property = $fixture['property'];
    $fixture['van'] = TransportVehicle::factory()->road()->for($property)->create(['name' => 'Van 1', 'seats' => 10]);
    $fixture['driver'] = TransportCrewMember::factory()->driver()->for($property)->create(['name' => 'Ali']);
    $fixture['transfers'] = collect(['09:40', '10:05', '10:20'])->map(function (string $time) use ($fixture, $property): UnitTransportLeg {
        $unit = ReservationUnit::factory()->for($fixture['reservation'])->create(['property_id' => $property->id, 'arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22', 'status' => UnitStatus::Confirmed]);

        return UnitTransportLeg::factory()->road()->create(['property_id' => $property->id, 'reservation_unit_id' => $unit->id, 'transport_route_id' => $fixture['in']->id, 'pickup_time' => $time]);
    })->all();

    return $fixture;
}

/** @param  array<string, mixed>  $fixture */
function transferRunUrl(array $fixture): string
{
    return route('transfers.run', $fixture['property']->code);
}

test('ticked transfers go on one van run with one driver and one pick-up time, and each change is logged', function () {
    $fixture = transferRunFixture();
    [$first, $second, $third] = $fixture['transfers'];

    $this->actingAs($fixture['owner'])->put(transferRunUrl($fixture), [
        'transfer_ids' => [$first->id, $second->id],
        'transfer_vehicle_id' => $fixture['van']->id,
        'transfer_driver_id' => $fixture['driver']->id,
        'pickup_time' => '10:00',
    ])->assertSessionHas('inertia.flash_data.toast.message', '2 transfers put on the run.');

    expect([...vanRunPicks($first), $first->fresh()->pickup_time])->toBe([$fixture['van']->id, $fixture['driver']->id, '10:00:00'])
        ->and($first->fresh()->transport_run_id)->toBe($second->fresh()->transport_run_id)
        ->and($second->fresh()->pickup_time)->toBe('10:00:00')
        ->and($third->fresh()->transport_run_id)->toBeNull()
        ->and(Activity::query()->where('event', 'reservation.transfer_assigned')->count())->toBe(2)
        ->and(Activity::query()->where('event', 'reservation.transfer_time_changed')->pluck('description')->all())->toBe(['Transfer in pick-up time 09:40 → 10:00.', 'Transfer in pick-up time 10:05 → 10:00.']);

    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$third->id], 'transfer_vehicle_id' => $fixture['van']->id])->assertSessionHasNoErrors();
    expect($third->fresh()->pickup_time)->toBe('10:20:00')
        ->and(vanRunPicks($third))->toBe([$fixture['van']->id, null]);
});

test('one refused transfer leaves the whole run unchanged', function () {
    $fixture = transferRunFixture();
    $other = transferRunFixture();
    [$first, $second] = $fixture['transfers'];
    $fixture['van']->update(['active' => false]);
    $this->actingAs($fixture['owner']);

    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id, $second->id], 'transfer_vehicle_id' => $fixture['van']->id, 'pickup_time' => '10:00'])
        ->assertSessionHas('inertia.flash_data.toast.message', 'Pick an available vehicle.');
    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id, $other['transfers'][0]->id], 'transfer_driver_id' => $fixture['driver']->id])
        ->assertSessionHas('inertia.flash_data.toast.message', 'A transfer is no longer on the run sheet. Reload the page.');

    expect($first->fresh()->pickup_time)->toBe('09:40:00')
        ->and($first->fresh()->transport_run_id)->toBeNull()
        ->and(Activity::query()->whereIn('event', ['reservation.transfer_assigned', 'reservation.transfer_time_changed'])->count())->toBe(0);
});

test('putting transfers on a run needs reservations.manage and a list of transfers', function () {
    $fixture = transferRunFixture();
    $viewer = User::factory()->for($fixture['property'])->withPermissions([PermissionEnum::ReservationsView])->create();

    $this->actingAs($viewer)->put(transferRunUrl($fixture), ['transfer_ids' => [$fixture['transfers'][0]->id]])->assertForbidden();
    $this->actingAs($fixture['owner'])->put(transferRunUrl($fixture), ['transfer_ids' => []])->assertSessionHasErrors('transfer_ids');
    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$fixture['transfers'][0]->id], 'pickup_time' => '25:00'])->assertSessionHasErrors('pickup_time');
});

test('emptying a run takes its transfers off the van and says so', function () {
    $fixture = transferRunFixture();
    [$first, $second] = $fixture['transfers'];
    $this->actingAs($fixture['owner'])->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id, $second->id], 'transfer_vehicle_id' => $fixture['van']->id, 'transfer_driver_id' => $fixture['driver']->id]);

    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id, $second->id], 'transfer_vehicle_id' => null, 'transfer_driver_id' => null])
        ->assertSessionHas('inertia.flash_data.toast.message', '2 transfers removed from the van.');

    expect($first->fresh()->transport_run_id)->toBeNull()
        ->and($second->fresh()->transport_run_id)->toBeNull();
});

test('a transfer is marked arrived once, logged once, and Undo clears who marked it', function () {
    $fixture = transferRunFixture();
    $transfer = $fixture['transfers'][0];
    $url = route('transfers.set-tick', [$fixture['property']->code, $transfer->id]);

    $this->actingAs($fixture['owner'])->put($url, ['ticked' => true])->assertRedirect();
    $this->put($url, ['ticked' => true])->assertRedirect();

    expect($transfer->fresh()->ticked_at)->not->toBeNull()
        ->and($transfer->fresh()->ticked_by)->toBe($fixture['owner']->id)
        ->and(Activity::query()->where('event', 'reservation.transfer_ticked')->count())->toBe(1);

    $this->put($url, ['ticked' => false])->assertRedirect();

    expect($transfer->fresh()->ticked_at)->toBeNull()
        ->and($transfer->fresh()->ticked_by)->toBeNull()
        ->and(Activity::query()->where('event', 'reservation.transfer_ticked')->count())->toBe(2);
});

test('Mark arrived on the bulk bar ticks every picked transfer, and ids of another property are a 404', function () {
    $fixture = transferRunFixture();
    [$first, $second, $third] = $fixture['transfers'];
    $url = route('transfers.tick', $fixture['property']->code);

    $this->actingAs($fixture['owner'])->put($url, ['transfer_ids' => [$first->id, $second->id], 'ticked' => true])->assertRedirect();

    expect($first->fresh()->ticked_at)->not->toBeNull()
        ->and($second->fresh()->ticked_at)->not->toBeNull()
        ->and($third->fresh()->ticked_at)->toBeNull();

    $other = transferFixture();
    $otherTransfer = UnitTransportLeg::factory()->road()->create(['property_id' => $other['property']->id, 'reservation_unit_id' => $other['unit']->id, 'transport_route_id' => $other['in']->id]);

    $this->put($url, ['transfer_ids' => [$third->id, $otherTransfer->id], 'ticked' => true])->assertNotFound();
    expect($third->fresh()->ticked_at)->toBeNull();
});

test('the note saves from the page, a blank note clears it, and an unchanged note logs nothing', function () {
    $fixture = transferRunFixture();
    $transfer = $fixture['transfers'][0];
    $url = route('transfers.note', [$fixture['property']->code, $transfer->id]);

    $this->actingAs($fixture['owner'])->put($url, ['note' => '  Child seat '])->assertRedirect();
    $this->put($url, ['note' => 'Child seat'])->assertRedirect();

    expect($transfer->fresh()->note)->toBe('Child seat')
        ->and(Activity::query()->where('event', 'reservation.transfer_note_set')->count())->toBe(1);

    $this->put($url, ['note' => ''])->assertRedirect();
    $this->put($url, ['note' => str_repeat('a', 201)])->assertSessionHasErrors('note');

    expect($transfer->fresh()->note)->toBeNull();
});

test('the tick and the note need reservations.manage, and a transfer of another property is a 404', function () {
    $fixture = transferRunFixture();
    $transfer = $fixture['transfers'][0];
    $viewer = User::factory()->for($fixture['property'])->withPermissions([PermissionEnum::ReservationsView])->create();

    $this->actingAs($viewer)->put(route('transfers.set-tick', [$fixture['property']->code, $transfer->id]), ['ticked' => true])->assertForbidden();
    $this->put(route('transfers.note', [$fixture['property']->code, $transfer->id]), ['note' => 'Hi'])->assertForbidden();
    $this->put(route('transfers.tick', $fixture['property']->code), ['transfer_ids' => [$transfer->id], 'ticked' => true])->assertForbidden();

    $other = transferFixture();
    $otherTransfer = UnitTransportLeg::factory()->road()->create(['property_id' => $other['property']->id, 'reservation_unit_id' => $other['unit']->id, 'transport_route_id' => $other['in']->id]);

    $this->actingAs($fixture['owner'])->put(route('transfers.set-tick', [$fixture['property']->code, $otherTransfer->id]), ['ticked' => true])->assertNotFound();
    $this->put(route('transfers.note', [$fixture['property']->code, $otherTransfer->id]), ['note' => 'Hi'])->assertNotFound();
});
