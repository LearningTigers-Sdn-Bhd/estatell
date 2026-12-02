<?php

use App\Models\BusinessDate;
use App\Models\Property;
use App\Models\UnitOwnerUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

test('the property dashboard shows only the linked unit owner’s ownerships, current first', function () {
    $property = unitOwnerProperty();
    $unitOwner = makeUnitOwner($property, ['name' => 'Linked Unit Owner']);
    $user = unitOwnerLogin($unitOwner);
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-12']);

    $ended = makeOwnedRoom($property, $unitOwner, 'A10', '2026-01-01', '2026-10-11');
    $current = makeOwnedRoom($property, $unitOwner, 'A20', '2026-02-01', '2026-10-12');
    makeOwnedRoom($property, $unitOwner, 'A30', '2026-10-13');
    makeOwnedRoom($property, makeUnitOwner($property), 'PRIVATE');
    $other = unitOwnerProperty();
    makeOwnedRoom($other, makeUnitOwner($other), 'OTHER');

    $this->actingAs($user)->get(route('owner.show', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->component('owner/show')
            ->where('ownerName', 'Linked Unit Owner')
            ->where('propertyCode', $property->code)
            ->where('showAmounts', false)
            ->where('stats.amountThisMonth', null)
            ->has('upcoming', 0)
            ->has('units', 3)
            ->where('units.0.roomId', $current->id)
            ->where('units.0.roomTypeName', '2BR Suite')
            ->where('units.0.since', '2026-02-01')
            ->where('units.0.until', '2026-10-12')
            ->where('units.0.current', true)
            ->where('units.1.roomId', $ended->id)
            ->where('units.1.current', false)
            ->where('units.2.roomNumber', 'A30')
            ->where('units.2.current', false));
});

test('the unit owner home opens the only accessible active property when there are no pending invitations', function () {
    $property = unitOwnerProperty();
    $user = unitOwnerLogin(makeUnitOwner($property));

    $this->actingAs($user)->get(route('owner.index'))->assertRedirectToRoute('owner.show', $property);
});

test('a link whose unit owner belongs to a different property grants no dashboard access', function () {
    $property = unitOwnerProperty();
    $other = unitOwnerProperty();
    $user = User::factory()->unitOwner()->create();
    UnitOwnerUser::factory()->for(makeUnitOwner($other))->for($user)->create(['property_id' => $property->id]);

    $this->actingAs($user)->get(route('owner.show', $property))->assertNotFound();
    $this->get(route('owner.index'))
        ->assertInertia(fn (Assert $page) => $page->has('properties', 0));
});

test('the unit owner home lists its own properties and invitations when a response is pending', function () {
    $active = unitOwnerProperty();
    $unitOwner = makeUnitOwner($active);
    $user = unitOwnerLogin($unitOwner);
    makeOwnedRoom($active, $unitOwner, 'A10');
    makeOwnedRoom($active, $unitOwner, 'A20', '2026-01-01', '2026-01-31');

    $pending = unitOwnerProperty();
    $invitedUnitOwner = makeUnitOwner($pending);
    $invitation = UnitOwnerUser::factory()->for($invitedUnitOwner)->for($user)->pending()->create();
    unitOwnerLogin(makeUnitOwner(unitOwnerProperty()), active: false);

    $this->actingAs($user)->get(route('owner.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('owner/index')
            ->has('properties', 1)
            ->where('properties.0.code', $active->code)
            ->where('properties.0.unitCount', 1)
            ->has('invitations', 1)
            ->where('invitations.0.linkId', $invitation->id)
            ->where('invitations.0.propertyName', $pending->name)
            ->where('invitations.0.unitOwnerName', $invitedUnitOwner->name));
});

test('adding units and booking nights does not add queries to the unit owner dashboard', function () {
    $property = unitOwnerProperty();
    $unitOwner = makeUnitOwner($property);
    $user = unitOwnerLogin($unitOwner);
    $firstRoom = makeOwnedRoom($property, $unitOwner, 'A10');
    bookRoomNights($firstRoom, '2026-10-15', '2026-10-17');
    $url = route('owner.show', $property);
    $this->actingAs($user);

    $queriesForDashboard = function () use ($url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->get($url)->assertOk();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    };

    $queries = $queriesForDashboard();

    foreach (['A20', 'A30', 'A40'] as $number) {
        $room = makeOwnedRoom($property, $unitOwner, $number);
        bookRoomNights($room, '2026-10-15', '2026-10-17');
    }

    expect($queriesForDashboard())->toBe($queries);
});

test('a staff login cannot open the unit owner home', function () {
    $user = User::factory()->owner()->for(Property::factory()->live())->create();

    $this->actingAs($user)->get(route('owner.index'))->assertNotFound();
});
