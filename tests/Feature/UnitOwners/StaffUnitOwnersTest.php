<?php

use App\Enums\Gender;
use App\Enums\PermissionEnum;
use App\Enums\UnitOwnerKind;
use App\Enums\UnitOwnerLinkStatus;
use App\Features\DoorLocks;
use App\Features\UnitOwners;
use App\Models\BusinessDate;
use App\Models\UnitOwner;
use App\Models\User;
use App\Navigation\SettingsNavigation;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = unitOwnerProperty();
    $this->staff = User::factory()->for($this->property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $this->url = route('settings.unit-owners.index', ['property' => $this->property]);
    $this->actingAs($this->staff);
});

test('staff can add, edit and archive a unit owner and archiving revokes the login', function () {
    $this->post($this->url, unitOwnerPayload(['name' => ' Maple Holdings ', 'login_email' => 'unit-owner@example.com']))
        ->assertSessionHasNoErrors()->assertRedirect($this->url);
    $unitOwner = $this->property->unitOwners()->sole();
    $link = $unitOwner->openLink()->sole();
    expect($unitOwner->name)->toBe('Maple Holdings');

    $this->put("$this->url/$unitOwner->id", unitOwnerPayload([
        'name' => 'Maple Suites',
        'phone' => '0123456789',
        'notes' => 'An office number',
        'login_email' => 'unit-owner@example.com',
    ]))->assertSessionHasNoErrors()->assertRedirect($this->url);
    expect($unitOwner->refresh()->only(['name', 'phone', 'notes']))->toBe([
        'name' => 'Maple Suites', 'phone' => '0123456789', 'notes' => 'An office number',
    ]);

    $this->delete("$this->url/$unitOwner->id")->assertRedirect($this->url);

    expect($unitOwner->refresh()->archived_at)->not->toBeNull()
        ->and($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Revoked)
        ->and($link->user->deactivated_at)->toBeNull();

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->has('owners', 0));

    $entries = Activity::forSubject($unitOwner)->where('event', 'like', 'unit-owner.%')->orderBy('id')->get();
    expect($entries->pluck('event')->all())->toBe([
        'unit-owner.login-set', 'unit-owner.created', 'unit-owner.updated', 'unit-owner.archived',
    ])->and($entries->pluck('properties.property_id')->unique()->all())->toBe([$this->property->id]);
});

test('staff cannot archive a unit owner with an open, current or future ownership', function (string $startsOn, ?string $endsOn) {
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-14']);
    $unitOwner = makeUnitOwner($this->property);
    makeOwnedRoom($this->property, $unitOwner, 'A-01', $startsOn, $endsOn);

    $this->delete("$this->url/$unitOwner->id")->assertRedirect($this->url)
        ->assertInertiaFlash('toast.type', 'error');

    expect($unitOwner->refresh()->archived_at)->toBeNull()
        ->and(Activity::forSubject($unitOwner)->where('event', 'unit-owner.archived')->exists())->toBeFalse();
})->with([
    'open' => ['2026-01-01', null],
    'ends today' => ['2026-01-01', '2026-10-14'],
    'future' => ['2026-11-01', '2026-12-01'],
]);

test('staff can archive a unit owner whose last ownership ended before the business date', function () {
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-14']);
    $unitOwner = makeUnitOwner($this->property);
    makeOwnedRoom($this->property, $unitOwner, 'A-01', '2026-01-01', '2026-10-13');

    $this->delete("$this->url/$unitOwner->id")->assertRedirect($this->url)
        ->assertInertiaFlash('toast.type', 'success');
    expect($unitOwner->refresh()->archived_at)->not->toBeNull();
});

test('active unit owner names are unique within a property regardless of case', function () {
    makeUnitOwner($this->property, ['name' => 'Maple Suites']);

    $this->post($this->url, unitOwnerPayload(['name' => 'maple suites']))->assertSessionHasErrors('name');
    expect(UnitOwner::query()->where('property_id', $this->property->id)->count())->toBe(1);
});

test('the amounts switch defaults off and saves to the property settings', function () {
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-12']);

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->component('settings/unit-owners/index')
        ->missing('showAmounts')
        ->where('today', '2026-10-12'));

    $this->put("$this->url/amounts", ['show_amounts' => true])->assertRedirect("$this->url/configuration");
    $this->get("$this->url/configuration")->assertInertia(fn (Assert $page) => $page->component('settings/unit-owners/configuration')->missing('owners')->where('showAmounts', true));

    $this->put("$this->url/amounts", ['show_amounts' => false])->assertRedirect("$this->url/configuration");
    $this->get("$this->url/configuration")->assertInertia(fn (Assert $page) => $page->component('settings/unit-owners/configuration')->missing('owners')->where('showAmounts', false));

    expect(Activity::forSubject($this->property)->where('event', 'unit-owner.amounts-visibility-set')->count())->toBe(2);
});

test('staff routes and navigation require permission and the feature', function () {
    Feature::for($this->property)->activate(DoorLocks::class);
    $this->get($this->url)->assertOk();
    $nav = fn (User $user) => array_map(
        fn ($item) => $item->title,
        app(SettingsNavigation::class)->groups($this->property, $user)[0]->items,
    );
    $labels = $nav($this->staff);
    expect($labels)->toContain('Door locks');
    expect($labels[array_search('Door locks', $labels, true) + 1] ?? null)->toBe('Unit owners');

    $withoutPermission = User::factory()->for($this->property)->withPermissions([PermissionEnum::RoomsView])->create();
    $this->actingAs($withoutPermission)->get($this->url)->assertForbidden();
    $this->post($this->url, unitOwnerPayload(['name' => 'Maple Suites']))->assertForbidden();
    expect($nav($withoutPermission))->not->toContain('Unit owners');

    Feature::for($this->property)->deactivate(UnitOwners::class);
    $this->actingAs($this->staff)->get($this->url)->assertNotFound();
    $this->put("$this->url/amounts", ['show_amounts' => true])->assertNotFound();
    expect($nav($this->staff))->not->toContain('Unit owners');
});

test('another property and its unit owner ids return 404', function () {
    $otherProperty = unitOwnerProperty();
    $unitOwner = makeUnitOwner($otherProperty);
    $this->get(route('settings.unit-owners.index', ['property' => $otherProperty]))->assertNotFound();
    $this->put("$this->url/$unitOwner->id", unitOwnerPayload(['name' => 'Maple']))->assertNotFound();
    $this->delete("$this->url/$unitOwner->id")->assertNotFound();
    $this->postJson("$this->url/$unitOwner->id/login/message")->assertNotFound();
});

test('staff without the permission get 404 while the feature is off, and 403 once it is on', function () {
    $frontDesk = User::factory()->for($this->property)->create();
    Feature::for($this->property)->deactivate(UnitOwners::class);

    $this->actingAs($frontDesk)->get($this->url)->assertNotFound();

    Feature::for($this->property)->activate(UnitOwners::class);
    $this->actingAs($frontDesk)->get($this->url)->assertForbidden();
});

test('staff can add a company unit owner with a person in charge', function () {
    $this->post($this->url, companyOwnerPayload(['login_email' => 'aisha@maple.example.com']))
        ->assertSessionHasNoErrors()->assertRedirect($this->url);

    $unitOwner = $this->property->unitOwners()->sole();
    expect($unitOwner->kind)->toBe(UnitOwnerKind::Company)
        ->and($unitOwner->registration_number)->toBe('202001012345')
        ->and($unitOwner->pic_name)->toBe('Aisha Rahman')
        ->and($unitOwner->pic_gender)->toBe(Gender::Female)
        ->and($unitOwner->identity_number)->toBeNull()
        ->and($unitOwner->phone)->toBeNull();

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->where('owners.0.kind', 'company')
        ->where('owners.0.registrationNumber', '202001012345')
        ->where('owners.0.picEmail', 'aisha@maple.example.com'));
});

test('an individual needs a name, IC, address, gender, phone and email', function (string $field) {
    $payload = unitOwnerPayload();
    unset($payload[$field]);

    $this->post($this->url, $payload)->assertSessionHasErrors($field);
    expect($this->property->unitOwners()->count())->toBe(0);
})->with(['name', 'identity_number', 'address', 'gender', 'phone', 'email']);

test('a company needs its registration number, address, email and every person in charge detail', function (string $field) {
    $payload = companyOwnerPayload();
    unset($payload[$field]);

    $this->post($this->url, $payload)->assertSessionHasErrors($field);
    expect($this->property->unitOwners()->count())->toBe(0);
})->with(['name', 'registration_number', 'address', 'email', 'pic_name', 'pic_identity_number', 'pic_gender', 'pic_phone', 'pic_email']);

test('an unknown kind or gender is refused', function () {
    $this->post($this->url, unitOwnerPayload(['kind' => 'trust']))->assertSessionHasErrors('kind');
    $this->post($this->url, unitOwnerPayload(['gender' => 'other']))->assertSessionHasErrors('gender');
});

test('changing a company to an individual clears the company fields', function () {
    $unitOwner = UnitOwner::factory()->company()->create(['property_id' => $this->property->id]);

    $this->put("$this->url/$unitOwner->id", unitOwnerPayload(['name' => $unitOwner->name]))
        ->assertSessionHasNoErrors();

    expect($unitOwner->refresh()->kind)->toBe(UnitOwnerKind::Individual)
        ->and($unitOwner->only(['registration_number', 'pic_name', 'pic_identity_number', 'pic_gender', 'pic_phone', 'pic_email']))
        ->each->toBeNull();
});
