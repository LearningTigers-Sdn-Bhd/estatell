<?php

use App\Features\UnitOwners;
use App\Models\Partner;
use App\Models\UnitOwnerUser;
use App\Models\User;
use Illuminate\Database\QueryException;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

/**
 * The foundation has no owner page yet, so the middleware is proven on a throwaway route.
 */
beforeEach(function () {
    $this->property = unitOwnerProperty();
    $this->owner = makeUnitOwner($this->property);
    $this->user = unitOwnerLogin($this->owner);
    Route::middleware(['web', 'auth', 'unit-owner'])->get('/owner-probe/{property:code}', fn () => response('ok'));
    $this->url = fn () => '/owner-probe/'.$this->property->code;
});

test('a unit owner with an Active link opens the property', function () {
    $this->actingAs($this->user)->get(($this->url)())->assertOk();
});

test('everyone else gets a 404', function (string $case) {
    $actor = match ($case) {
        'staff' => User::factory()->owner()->for($this->property)->create(),
        'admin' => User::factory()->admin()->create(),
        'partner' => User::factory()->partner(Partner::factory()->create())->create(),
        'company user' => User::factory()->companyUser()->create(),
        'unit owner without a link' => User::factory()->unitOwner()->create(),
        'pending link' => unitOwnerLogin(makeUnitOwner($this->property), active: false),
        default => $this->user,
    };

    match ($case) {
        'revoked link' => $this->user->unitOwnerLinks()->update(['status' => 'revoked', 'revoked_at' => now()]),
        'archived owner' => $this->owner->forceFill(['archived_at' => now()])->save(),
        'property not live' => $this->property->forceFill(['status' => 'suspended'])->save(),
        'feature off' => Feature::for($this->property)->deactivate(UnitOwners::class),
        default => null,
    };

    $this->actingAs($actor)->get(($this->url)())->assertNotFound();
})->with(['staff', 'admin', 'partner', 'company user', 'unit owner without a link', 'pending link', 'revoked link', 'archived owner', 'property not live', 'feature off']);

test('a deactivated unit owner login is signed out before the property opens', function () {
    $this->user->forceFill(['deactivated_at' => now()])->save();

    $this->actingAs($this->user)->get(($this->url)())->assertRedirect();
});

test('a link at one property does not open another property', function () {
    $other = unitOwnerProperty();

    $this->actingAs($this->user)->get('/owner-probe/'.$other->code)->assertNotFound();
});

test('a user cannot be two kinds at once', function () {
    expect(fn () => User::factory()->unitOwner()->companyUser()->create())->toThrow(QueryException::class);
});

test('a link whose unit owner belongs to another property gets a 404', function () {
    $other = unitOwnerProperty();
    $foreignOwner = makeUnitOwner($other);
    $user = User::factory()->unitOwner()->create();
    UnitOwnerUser::factory()->for($foreignOwner)->state(['property_id' => $this->property->id, 'user_id' => $user->id])->create();

    $this->actingAs($user)->get(($this->url)())->assertNotFound();
});
