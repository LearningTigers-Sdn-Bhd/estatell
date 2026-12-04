<?php

use App\Features\UnitOwners;
use App\Models\UnitOwnerUser;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

test('outside a property the unit owner navigation has only Dashboard', function () {
    $user = User::factory()->unitOwner()->create();

    $this->actingAs($user)->get(route('owner.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('ownerNavigation', 1)
            ->where('ownerNavigation.0.title', 'Dashboard')
            ->where('ownerNavigation.0.href', '/owner')
            ->where('ownerNavigation.0.active', true)
            ->where('ownerProperty', null)
            ->where('ownerSwitcher', null));
});

test('inside a property the sidebar lists the unit owner pages and other accessible properties', function () {
    $current = unitOwnerProperty();
    $user = unitOwnerLogin(makeUnitOwner($current));
    $other = unitOwnerProperty();
    UnitOwnerUser::factory()->for(makeUnitOwner($other))->for($user)->create();
    UnitOwnerUser::factory()->for(makeUnitOwner(unitOwnerProperty()))->for($user)->pending()->create();
    UnitOwnerUser::factory()->for(makeUnitOwner(unitOwnerProperty()))->for($user)->revoked()->create();
    $disabled = unitOwnerProperty();
    UnitOwnerUser::factory()->for(makeUnitOwner($disabled))->for($user)->create();
    Feature::for($disabled)->deactivate(UnitOwners::class);
    unitOwnerLogin(makeUnitOwner(unitOwnerProperty()));

    $this->actingAs($user)->get(route('owner.show', $current))
        ->assertInertia(fn (Assert $page) => $page
            ->has('ownerNavigation', 6)
            ->where('ownerNavigation.0.title', 'Dashboard')
            ->where('ownerNavigation.0.active', true)
            ->where('ownerNavigation.1.title', 'Calendar')
            ->where('ownerNavigation.1.href', route('owner.calendar', $current, absolute: false))
            ->where('ownerNavigation.2.title', 'Bookings')
            ->where('ownerNavigation.3.title', 'Summary')
            ->where('ownerNavigation.4.title', 'Statements')
            ->where('ownerNavigation.4.href', route('owner.statements', $current, absolute: false))
            ->where('ownerNavigation.5.title', 'Bank details')
            ->where('ownerProperty.code', $current->code)
            ->where('ownerProperty.logoUrl', null)
            ->has('ownerSwitcher', 1)
            ->where('ownerSwitcher.0.code', $other->code)
            ->where('ownerSwitcher.0.name', $other->name));
});

test('unit owner shared props exclude staff and other account data even inside a property', function () {
    $property = unitOwnerProperty();
    $user = unitOwnerLogin(makeUnitOwner($property));

    $this->actingAs($user)->get(route('owner.show', $property))
        ->assertInertia(fn (Assert $page) => $page
            ->has('ownerNavigation', 6)
            ->where('auth.user.is_unit_owner', true)
            ->where('property', null)
            ->missing('auth.user.property_id')
            ->missing('auth.user.roles')
            ->missing('businessDate')
            ->missing('navigation')
            ->missing('adminNavigation')
            ->missing('portalNavigation')
            ->missing('partnerNavigation')
            ->missing('propertySwitcher')
            ->missing('propertyGroup')
            ->missing('groupSwitcher')
            ->missing('commandShortcuts')
            ->missing('channelRemovals')
            ->missing('onboarding'));
});

test('the account page for a unit owner gets a null impersonation prop so its banner does not crash', function () {
    $user = User::factory()->unitOwner()->create();

    $this->actingAs($user)->get(route('account.profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/profile')
            ->where('impersonation', null)
            ->has('accountNavigation'));
});
