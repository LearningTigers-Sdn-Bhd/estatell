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

test('a van and driver typed by name are added with the name and an optional plate or phone, and staff without settings.manage can add them', function () {
    $fixture = transferRunFixture();
    [$first] = $fixture['transfers'];
    $clerk = User::factory()->for($fixture['property'])->withPermissions([PermissionEnum::ReservationsView, PermissionEnum::ReservationsManage])->create();

    $this->actingAs($clerk)->put(transferRunUrl($fixture), [
        'transfer_ids' => [$first->id],
        'transfer_vehicle_name' => '  Van rent Ali ',
        'transfer_driver_name' => 'Jimmy',
        'transfer_vehicle_registration' => ' SAB 1234 A ',
        'transfer_vehicle_seats' => '12',
        'transfer_driver_phone' => '012-345 6789',
    ])->assertSessionHas('inertia.flash_data.toast.message', '1 transfer put on the run.');

    $van = TransportVehicle::query()->where('name', 'Van rent Ali')->sole();
    $jimmy = TransportCrewMember::query()->where('name', 'Jimmy')->sole();

    expect(vanRunPicks($first))->toBe([$van->id, $jimmy->id])
        ->and([$van->mode->value, $van->registration, $van->seats, $van->active])->toBe(['road', 'SAB 1234 A', 12, true])
        ->and([$jimmy->phone, $jimmy->works_for, $jimmy->active])->toBe(['+60123456789', null, true])
        ->and(Activity::query()->where('event', 'transport_vehicle.created')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'transport_crew.created')->count())->toBe(1);
});

test('a typed name that is already on the list is reused whatever its case, and turned back on when it is off', function () {
    $fixture = transferRunFixture();
    [$first] = $fixture['transfers'];
    $fixture['van']->update(['active' => false]);
    $boat = TransportVehicle::factory()->boat()->for($fixture['property'])->create(['name' => 'Speedy']);

    $this->actingAs($fixture['owner'])->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id], 'transfer_vehicle_name' => 'van 1', 'transfer_driver_name' => 'ALI', 'transfer_vehicle_registration' => 'NEW 1', 'transfer_vehicle_seats' => 99, 'transfer_driver_phone' => '0198765432'])
        ->assertSessionHasNoErrors();

    expect(vanRunPicks($first))->toBe([$fixture['van']->id, $fixture['driver']->id])
        ->and($fixture['van']->fresh()->active)->toBeTrue()
        ->and($fixture['van']->fresh()->registration)->not->toBe('NEW 1')
        ->and($fixture['van']->fresh()->seats)->not->toBe(99)
        ->and($fixture['driver']->fresh()->phone)->not->toBe('+60198765432')
        ->and(TransportVehicle::query()->count())->toBe(2)
        ->and(TransportCrewMember::query()->count())->toBe(1);

    // A boat with the same name is not a van.
    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id], 'transfer_vehicle_name' => 'Speedy'])->assertSessionHasNoErrors();
    expect(vanRunPicks($first)[0])->not->toBe($boat->id)
        ->and(TransportVehicle::query()->where('name', 'Speedy')->count())->toBe(2);
});

test('a refused run adds no van or driver, and a name cannot come with an id', function () {
    $fixture = transferRunFixture();
    $other = transferRunFixture();
    $this->actingAs($fixture['owner']);

    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$fixture['transfers'][0]->id, $other['transfers'][0]->id], 'transfer_vehicle_name' => 'Van rent Ali', 'transfer_driver_name' => 'Jimmy'])
        ->assertSessionHas('inertia.flash_data.toast.message', 'A transfer is no longer on the run sheet. Reload the page.');
    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$fixture['transfers'][0]->id], 'transfer_vehicle_id' => $fixture['van']->id, 'transfer_vehicle_name' => 'Van rent Ali'])
        ->assertSessionHasErrors('transfer_vehicle_name');

    expect(TransportVehicle::query()->where('name', 'Van rent Ali')->exists())->toBeFalse()
        ->and(TransportCrewMember::query()->where('name', 'Jimmy')->exists())->toBeFalse()
        ->and(Activity::query()->whereIn('event', ['transport_vehicle.created', 'transport_crew.created'])->count())->toBe(0);
});

test('a guide goes on the van run beside the driver, a new guide is added by name, and no guide removes them', function () {
    $fixture = transferRunFixture();
    [$first, $second] = $fixture['transfers'];
    $guide = TransportCrewMember::factory()->for($fixture['property'])->create(['name' => 'Siti']);
    $this->actingAs($fixture['owner']);

    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id, $second->id], 'transfer_vehicle_id' => $fixture['van']->id, 'transfer_driver_id' => $fixture['driver']->id, 'transfer_guide_id' => $guide->id, 'pickup_time' => '10:00'])
        ->assertSessionHasNoErrors();
    $run = $first->fresh()->transportRun;

    expect($run->crew->map(fn ($member): array => [$member->name, (bool) $member->pivot->in_charge])->all())->toBe([['Ali', true], ['Siti', false]])
        ->and(Activity::query()->where('event', 'van_run.guide_set')->pluck('description')->all())->toBe(['Guide set: Siti.']);

    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id, $second->id], 'transfer_vehicle_id' => $fixture['van']->id, 'transfer_driver_id' => $fixture['driver']->id, 'transfer_guide_name' => 'Mat', 'transfer_guide_phone' => '0123456789'])
        ->assertSessionHasNoErrors();

    expect($run->fresh()->crew->pluck('name')->all())->toBe(['Ali', 'Mat'])
        ->and(TransportCrewMember::query()->where('name', 'Mat')->value('phone'))->toBe('+60123456789');

    $this->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id, $second->id], 'transfer_vehicle_id' => $fixture['van']->id, 'transfer_driver_id' => $fixture['driver']->id])
        ->assertSessionHasNoErrors();

    expect($run->fresh()->crew->pluck('name')->all())->toBe(['Ali'])
        ->and(Activity::query()->where('event', 'van_run.guide_set')->count())->toBe(3);
});

test('transfers that end on two van runs get the same guide on each run', function () {
    $fixture = transferRunFixture();
    [$first, $second] = $fixture['transfers'];
    $guide = TransportCrewMember::factory()->for($fixture['property'])->create(['name' => 'Siti']);

    $this->actingAs($fixture['owner'])->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id, $second->id], 'transfer_vehicle_id' => $fixture['van']->id, 'transfer_driver_id' => $fixture['driver']->id, 'transfer_guide_id' => $guide->id])
        ->assertSessionHasNoErrors();

    $runs = collect([$first, $second])->map(fn (UnitTransportLeg $transfer) => $transfer->fresh()->transportRun);

    expect($runs->pluck('id')->unique()->count())->toBe(2)
        ->and($runs->map(fn ($run): array => $run->crew->pluck('name')->all())->all())->toBe([['Ali', 'Siti'], ['Ali', 'Siti']])
        ->and(Activity::query()->where('event', 'van_run.guide_set')->count())->toBe(2);
});

test('a guide who is off or of another property is refused and nothing changes', function () {
    $fixture = transferRunFixture();
    $first = $fixture['transfers'][0];
    $off = TransportCrewMember::factory()->for($fixture['property'])->create(['name' => 'Off', 'active' => false]);
    $elsewhere = TransportCrewMember::factory()->create(['name' => 'Elsewhere']);
    $this->actingAs($fixture['owner']);

    foreach ([$off, $elsewhere] as $guide) {
        $this->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id], 'transfer_vehicle_id' => $fixture['van']->id, 'transfer_driver_id' => $fixture['driver']->id, 'transfer_guide_id' => $guide->id])
            ->assertSessionHas('inertia.flash_data.toast.message', 'Pick an available guide.');
    }

    expect($first->fresh()->transport_run_id)->toBeNull();
});

test('the run sheet names the guide of each van run', function () {
    $fixture = transferRunFixture();
    $first = $fixture['transfers'][0];
    $guide = TransportCrewMember::factory()->for($fixture['property'])->create(['name' => 'Siti']);
    $this->actingAs($fixture['owner'])->put(transferRunUrl($fixture), ['transfer_ids' => [$first->id], 'transfer_vehicle_id' => $fixture['van']->id, 'transfer_driver_id' => $fixture['driver']->id, 'transfer_guide_id' => $guide->id]);

    $this->get(route('transfers.index', [$fixture['property']->code, 'date' => '2026-10-20']))
        ->assertInertia(fn ($page) => $page->where('rows.0.guideId', $guide->id)->where('rows.0.driverId', $fixture['driver']->id));
});
