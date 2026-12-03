<?php

use App\Enums\UnitOwnerLinkStatus;
use App\Features\UnitOwners;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

test('accepting a pending link grants access to its property', function () {
    $property = unitOwnerProperty();
    $user = unitOwnerLogin(makeUnitOwner($property), active: false);
    $link = $user->unitOwnerLinks()->sole();

    $this->actingAs($user)->get(route('owner.show', $property))->assertNotFound();

    $this->post(route('owner.links.accept', $link))->assertRedirectToRoute('owner.index');

    $link->refresh();
    expect($link->status)->toBe(UnitOwnerLinkStatus::Active)
        ->and($link->accepted_at?->equalTo(now()))->toBeTrue();

    $this->get(route('owner.show', $property))
        ->assertInertia(fn (Assert $page) => $page->component('owner/show'));
    $this->post(route('owner.links.accept', $link))->assertNotFound();
});

test('responding to another login’s invitation returns 404', function (string $action) {
    $property = unitOwnerProperty();
    $recipient = unitOwnerLogin(makeUnitOwner($property), active: false);
    $link = $recipient->unitOwnerLinks()->sole();
    $other = unitOwnerLogin(makeUnitOwner($property));

    $this->actingAs($other)->post(route('owner.links.'.$action, $link))->assertNotFound();

    expect($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Pending);
})->with(['accept', 'decline']);

test('declining an invitation revokes the link and removes it from the home page', function () {
    $property = unitOwnerProperty();
    $user = unitOwnerLogin(makeUnitOwner($property), active: false);
    $link = $user->unitOwnerLinks()->sole();

    $this->actingAs($user)->post(route('owner.links.decline', $link))->assertRedirectToRoute('owner.index');

    $link->refresh();
    expect($link->status)->toBe(UnitOwnerLinkStatus::Revoked)
        ->and($link->revoked_at?->equalTo(now()))->toBeTrue()
        ->and($link->accepted_at)->toBeNull();

    $this->get(route('owner.index'))->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
    $this->get(route('owner.show', $property))->assertNotFound();
    $this->post(route('owner.links.accept', $link))->assertNotFound();
    $this->post(route('owner.links.decline', $link))->assertNotFound();
});

test('declining an active link returns 404 and preserves access', function () {
    $property = unitOwnerProperty();
    $user = unitOwnerLogin(makeUnitOwner($property));
    $link = $user->unitOwnerLinks()->sole();

    $this->actingAs($user)->post(route('owner.links.decline', $link))->assertNotFound();

    expect($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Active);
});

test('a malformed link ID returns 404 without querying unit owner links', function () {
    $user = unitOwnerLogin(makeUnitOwner(unitOwnerProperty()), active: false);
    DB::enableQueryLog();

    try {
        $this->actingAs($user)->post(route('owner.links.accept', 'abc'))->assertNotFound();

        expect(collect(DB::getQueryLog())->pluck('query')->implode(' '))->not->toContain('unit_owner_users');
    } finally {
        DB::disableQueryLog();
    }
});

test('a pending invitation is hidden and cannot be accepted while its property is not live, the feature is off or the unit owner is archived', function (string $case) {
    $property = unitOwnerProperty();
    $owner = makeUnitOwner($property);
    $user = unitOwnerLogin($owner, active: false);
    $link = $user->unitOwnerLinks()->sole();

    match ($case) {
        'property not live' => $property->forceFill(['status' => 'suspended'])->save(),
        'feature off' => Feature::for($property)->deactivate(UnitOwners::class),
        'archived owner' => $owner->forceFill(['archived_at' => now()])->save(),
    };

    $this->withoutVite()->actingAs($user)->get(route('owner.index'))
        ->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
    $this->post(route('owner.links.accept', $link))->assertNotFound();

    expect($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Pending);
})->with(['property not live', 'feature off', 'archived owner']);
