<?php

use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\TransportCrewMember;
use App\Models\TransportDeparture;
use App\Models\TransportRun;
use App\Models\TransportVehicle;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

/**
 * An owner of a property whose Transportation feature uses the given modes.
 *
 * @param  list<string>  $modes
 * @return array{owner: User, property: Property}
 */
function transportSettingsSetup(array $modes = ['boat', 'road']): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    Feature::for($property)->activate(Transportation::class, $modes);

    return ['owner' => $owner, 'property' => $property];
}

test('a property with both modes picks the mode of a new vehicle, and a boat and a van may share a name', function () {
    ['owner' => $owner, 'property' => $property] = transportSettingsSetup();
    $code = $property->code;

    $this->actingAs($owner)->post(route('settings.transportation.vehicles.store', $code), ['name' => 'Van 1'])->assertSessionHasErrors('mode');
    $this->post(route('settings.transportation.vehicles.store', $code), ['mode' => 'road', 'name' => 'Van 1', 'registration' => ' SA 1234 B ', 'seats' => '10'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Van 1 added.']);
    $this->post(route('settings.transportation.vehicles.store', $code), ['mode' => 'boat', 'name' => 'van 1'])->assertSessionHasNoErrors();
    $this->post(route('settings.transportation.vehicles.store', $code), ['mode' => 'road', 'name' => 'VAN 1'])->assertSessionHasErrors('name');

    $van = TransportVehicle::query()->ofMode(TransportMode::Road)->sole();
    expect($van->registration)->toBe('SA 1234 B')->and($van->seats)->toBe(10)
        ->and(TransportVehicle::query()->ofMode(TransportMode::Boat)->sole()->name)->toBe('van 1')
        ->and(Activity::query()->where('event', 'transport_vehicle.created')->count())->toBe(2);

    $this->get(route('settings.transportation.vehicles.index', $code))
        ->assertInertia(fn (Assert $page) => $page->component('settings/transportation/vehicles')
            ->where('modes', ['boat', 'road'])
            ->where('modeOptions.1', ['value' => 'road', 'label' => 'Road'])
            ->has('vehicles', 2)
            ->where('vehicles.0.mode', 'boat'));
});

test('a property with one mode needs no mode, and an edit keeps the vehicle mode whatever is sent', function () {
    ['owner' => $owner, 'property' => $property] = transportSettingsSetup(['boat']);
    $code = $property->code;

    $this->actingAs($owner)->post(route('settings.transportation.vehicles.store', $code), ['name' => 'MV Sand Bay 1', 'seats' => '20'])->assertSessionHasNoErrors();
    $this->post(route('settings.transportation.vehicles.store', $code), ['mode' => 'road', 'name' => 'Van 1'])->assertSessionHasErrors('mode');
    $boat = TransportVehicle::query()->sole();
    expect($boat->mode)->toBe(TransportMode::Boat)->and($boat->seats)->toBe(20);

    foreach (['0', '-3', 'abc'] as $bad) {
        $this->put(route('settings.transportation.vehicles.update', [$code, $boat]), ['name' => 'MV Sand Bay 1', 'seats' => $bad])->assertSessionHasErrors('seats');
    }

    $this->put(route('settings.transportation.vehicles.update', [$code, $boat]), ['mode' => 'road', 'name' => 'MV Sand Bay 1', 'seats' => '', 'active' => '0'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'MV Sand Bay 1 is unavailable.']);
    expect($boat->refresh()->mode)->toBe(TransportMode::Boat)->and($boat->seats)->toBeNull()->and($boat->active)->toBeFalse();

    // The Dialog sends no active: the boat stays unavailable.
    $this->put(route('settings.transportation.vehicles.update', [$code, $boat]), ['name' => 'MV Sand Bay 1', 'seats' => '12'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'MV Sand Bay 1 saved.']);
    expect($boat->refresh()->seats)->toBe(12)->and($boat->active)->toBeFalse();

    // Last, because a failed statement aborts the test transaction.
    expect(fn () => DB::table('transport_vehicles')->where('id', $boat->id)->update(['seats' => 0]))->toThrow(QueryException::class);
});

test('the crew is one list: phones are stored as E.164, works for is optional, and the switch keeps the row', function () {
    ['owner' => $owner, 'property' => $property] = transportSettingsSetup(['road']);
    $code = $property->code;

    $this->actingAs($owner)->post(route('settings.transportation.crew.store', $code), ['name' => 'Din', 'phone' => ' 013-222 1111 ', 'works_for' => ' Kina Tours '])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Din added.']);
    $this->post(route('settings.transportation.crew.store', $code), ['name' => 'Awang', 'phone' => '12'])->assertSessionHasErrors('phone');
    $this->post(route('settings.transportation.crew.store', $code), ['name' => 'din'])->assertSessionHasErrors('name');

    $din = TransportCrewMember::query()->sole();
    expect($din->phone)->toBe('+60132221111')->and($din->works_for)->toBe('Kina Tours')->and($din->active)->toBeTrue()
        ->and(Activity::query()->where('event', 'transport_crew.created')->count())->toBe(1);

    $this->put(route('settings.transportation.crew.update', [$code, $din]), ['name' => 'Din', 'phone' => '013-222 1111', 'works_for' => 'Kina Tours', 'active' => '0'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Din is unavailable.']);

    // The Dialog sends no active, so an edit keeps the person's own state.
    $this->put(route('settings.transportation.crew.update', [$code, $din]), ['name' => 'DIN', 'phone' => '', 'works_for' => '']);
    expect($din->refresh()->active)->toBeFalse()->and($din->name)->toBe('DIN')->and($din->phone)->toBeNull()->and($din->works_for)->toBeNull()
        ->and(Activity::query()->where('event', 'transport_crew.updated')->count())->toBe(2);

    $this->get(route('settings.transportation.crew.index', $code))
        ->assertInertia(fn (Assert $page) => $page->component('settings/transportation/crew')->where('modes', ['road'])->where('crew.0.name', 'DIN'));
});

test('the pages need the feature, settings.manage and the property, and a vehicle of a mode that is off is a 404', function () {
    ['owner' => $owner, 'property' => $property] = transportSettingsSetup(['road']);
    $code = $property->code;
    $boat = TransportVehicle::factory()->boat()->for($property)->create();
    $otherCrew = TransportCrewMember::factory()->create();
    $staff = User::factory()->for($property)->withPermissions(['reservations.view'])->create();

    $this->actingAs($staff)->get(route('settings.transportation.vehicles.index', $code))->assertForbidden();
    $this->actingAs($owner)->put(route('settings.transportation.crew.update', [$code, $otherCrew]), ['name' => 'X'])->assertNotFound();
    $this->put(route('settings.transportation.vehicles.update', [$code, $boat]), ['name' => 'X'])->assertNotFound();
    $this->get(route('settings.transportation.vehicles.index', $code))
        ->assertInertia(fn (Assert $page) => $page->has('vehicles', 0));

    ['owner' => $offOwner, 'property' => $off] = transportSettingsSetup([]);
    $this->actingAs($offOwner)->get(route('settings.transportation.crew.index', $off->code))->assertNotFound();
});

test('Transportation opens on its first tab, and the old boat and transfer settings links lead to the new tabs', function () {
    ['owner' => $owner, 'property' => $property] = transportSettingsSetup();
    $code = $property->code;

    $this->actingAs($owner)->get(route('settings.transportation', $code))->assertRedirect(route('settings.transportation.routes.index', $code));
    $this->get("/p/{$code}/settings/transfers/routes")->assertRedirect(route('settings.transportation.routes.index', $code));
    $this->get("/p/{$code}/settings/boats/departures")->assertRedirect(route('settings.transportation.boat-schedules.index', $code));
    $this->get("/p/{$code}/settings/boats/boats")->assertRedirect(route('settings.transportation.vehicles.index', $code));
    $this->get("/p/{$code}/settings/transfers/vehicles")->assertRedirect(route('settings.transportation.vehicles.index', $code));
    $this->get("/p/{$code}/settings/boats/crew")->assertRedirect(route('settings.transportation.crew.index', $code));
    $this->get("/p/{$code}/settings/transfers/drivers")->assertRedirect(route('settings.transportation.crew.index', $code));

    Feature::for($property)->activate(Transportation::class, ['boat']);
    $this->get(route('settings.transportation', $code))->assertRedirect(route('settings.transportation.routes.index', $code));
    $this->get(route('settings.transportation.fares.index', $code))->assertInertia(fn (Assert $page) => $page->where('modes', ['boat']));
});

test('a crew member on past or cancelled trips only is deleted, taken off default crews, and past trips keep them', function () {
    ['owner' => $owner, 'property' => $property] = transportSettingsSetup();
    $member = TransportCrewMember::factory()->for($property)->create(['name' => 'Azman']);
    $departure = TransportDeparture::factory()->create(['property_id' => $property->id]);
    $departure->crew()->attach($member->id, ['in_charge' => true]);
    $pastRun = TransportRun::factory()->create(['property_id' => $property->id, 'transport_departure_id' => $departure->id, 'date' => '2026-10-10']);
    $pastRun->crew()->attach($member->id, ['in_charge' => true]);
    $cancelled = TransportRun::factory()->create(['property_id' => $property->id, 'transport_departure_id' => $departure->id, 'date' => '2026-10-20', 'cancelled_at' => now()]);
    $cancelled->crew()->attach($member->id, ['in_charge' => true]);

    $this->actingAs($owner)
        ->delete(route('settings.transportation.crew.destroy', [$property->code, $member]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Azman deleted.']);

    expect(TransportCrewMember::query()->count())->toBe(0)
        ->and($departure->crew()->count())->toBe(0)
        ->and($pastRun->crew()->pluck('name')->all())->toBe(['Azman'])
        ->and(Activity::query()->where('event', 'transport_crew.deleted')->sole()->properties['departures'])->toBe(1);

    $this->post(route('settings.transportation.crew.store', $property->code), ['name' => 'Azman', 'phone' => ''])->assertSessionHasNoErrors();
});

test('a crew member on a trip from the business date on cannot be deleted, and the page counts the trips', function () {
    ['owner' => $owner, 'property' => $property] = transportSettingsSetup();
    $member = TransportCrewMember::factory()->for($property)->create(['name' => 'Azman']);
    $run = TransportRun::factory()->create(['property_id' => $property->id, 'transport_departure_id' => TransportDeparture::factory()->create(['property_id' => $property->id])->id, 'date' => '2026-10-14']);
    $run->crew()->attach($member->id, ['in_charge' => true]);

    $this->actingAs($owner)
        ->delete(route('settings.transportation.crew.destroy', [$property->code, $member]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Azman is on upcoming trips. Take them off those trips first, or turn them off.']);

    expect($member->fresh())->not->toBeNull();

    $this->get(route('settings.transportation.crew.index', $property->code))->assertInertia(fn (Assert $page) => $page->where('crew.0.upcomingTrips', 1));
});

test('deleting a crew member needs settings.manage and stays inside the property', function () {
    ['property' => $property] = transportSettingsSetup();
    $frontDesk = User::factory()->for($property)->withPermissions(['front-desk.view'])->create();
    $mine = TransportCrewMember::factory()->for($property)->create();
    ['owner' => $owner, 'property' => $otherProperty] = transportSettingsSetup();
    $theirs = TransportCrewMember::factory()->for($property)->create();

    $this->actingAs($frontDesk)->delete(route('settings.transportation.crew.destroy', [$property->code, $mine]))->assertForbidden();
    $this->actingAs($owner)->delete(route('settings.transportation.crew.destroy', [$otherProperty->code, $theirs]))->assertNotFound();

    expect(TransportCrewMember::query()->count())->toBe(2);
});
