<?php

use App\Actions\CityLedger\SetCompanyPortalLogin;
use App\Actions\Onboarding\RefreshPendingTemporaryPasswords;
use App\Enums\DefaultRoleEnum;
use App\Enums\MailActorType;
use App\Enums\PortalLoginOutcome;
use App\Enums\PortalLoginRefusal;
use App\Models\Company;
use App\Models\Partner;
use App\Models\Role;
use App\Models\User;
use App\Notifications\NewDeviceCodeNotification;
use App\Services\Notifications\MailActorResolver;
use App\Services\Reservations\SalesPeople;
use App\Services\Staff\PendingCompanyUsers;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

test('sign-in and the workspace link send every account kind to its own home', function (string $kind, string $homeRoute) {
    $property = unitOwnerProperty();
    $factory = User::factory()->withoutDeviceCheck();
    $user = match ($kind) {
        'staff' => $factory->for($property)->create(),
        'partner' => $factory->partner()->create(),
        'admin' => $factory->admin()->create(),
        'company' => $factory->companyUser()->create(),
        'unit owner' => $factory->unitOwner()->create(),
    };
    $home = route($homeRoute, $kind === 'staff' ? ['property' => $property->code] : []);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect($kind === 'staff' ? route('home.redirect', absolute: false) : $home);
    $this->assertAuthenticatedAs($user);
    $this->get(route('home.redirect'))->assertRedirect($home);
})->with([
    'staff' => ['staff', 'dashboard'],
    'partner' => ['partner', 'partner.properties.index'],
    'admin' => ['admin', 'admin.dashboard'],
    'company' => ['company', 'portal.index'],
    'unit owner' => ['unit owner', 'owner.index'],
]);

test('an expired unit owner password is refused with the portal password guidance', function () {
    $user = User::factory()->unitOwner()->withTemporaryPassword('password')->create([
        'temporary_password_expires_at' => now()->subDay(),
    ]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'This temporary password has expired. Ask the property that gave you this login for a new one.']);
    $this->assertGuest();
});

test('a unit owner must verify a new browser before signing in', function () {
    Notification::fake();
    $user = User::factory()->unitOwner()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirectToRoute('login.otp.show');
    $this->assertGuest();
    Notification::assertSentTo($user, NewDeviceCodeNotification::class);
});

test('a unit owner with a temporary password must set a new password before opening the workspace', function () {
    $user = User::factory()->unitOwner()->withTemporaryPassword()->create();

    $this->actingAs($user)->get(route('owner.index'))->assertRedirectToRoute('account.set-password.edit');
});

test('the unit owner workspace requires a verified email', function () {
    $user = User::factory()->unitOwner()->unverified()->create();

    $this->actingAs($user)->get(route('owner.index'))->assertRedirectToRoute('verification.notice');
});

test('a linked unit owner gets 404 in the staff, company, admin and partner workspaces', function () {
    $property = unitOwnerProperty();
    $user = unitOwnerLogin(makeUnitOwner($property));

    $this->actingAs($user);
    $this->get(route('dashboard', $property->code))->assertNotFound();
    $this->get(route('portal.index'))->assertNotFound();
    $this->get(route('admin.dashboard'))->assertNotFound();
    $this->get(route('partner.properties.index'))->assertNotFound();
});

test('other account kinds get 404 on a unit owner property route', function (string $kind) {
    $property = unitOwnerProperty();
    $user = match ($kind) {
        'staff' => User::factory()->for($property)->create(),
        'partner' => User::factory()->partner()->create(),
        'admin' => User::factory()->admin()->create(),
        'company' => User::factory()->companyUser()->create(),
    };

    $this->actingAs($user)->get(route('owner.show', $property->code))->assertNotFound();
})->with(['staff', 'partner', 'admin', 'company']);

test('the database refuses a unit owner combined with any other account kind', function (string $kind) {
    $factory = User::factory()->unitOwner();
    $factory = match ($kind) {
        'staff' => $factory->state(['property_id' => unitOwnerProperty()->id]),
        'partner' => $factory->partner(),
        'admin' => $factory->admin(),
        'company' => $factory->companyUser(),
    };

    expect(fn () => DB::transaction(fn () => $factory->create()))
        ->toThrow(QueryException::class, 'users_one_kind_check');
})->with(['staff', 'partner', 'admin', 'company']);

test('a staff invitation refuses an email belonging to a unit owner login', function () {
    Notification::fake();
    $property = unitOwnerProperty();
    $staff = User::factory()->for($property)->owner()->create();
    $unitOwnerUser = unitOwnerLogin(makeUnitOwner($property));
    $role = Role::query()->where('property_id', $property->id)->where('default_role', DefaultRoleEnum::FrontDesk)->firstOrFail();

    $this->actingAs($staff)
        ->post(route('settings.staff.invitations.store', $property->code), [
            'email' => strtoupper($unitOwnerUser->email),
            'role_id' => $role->id,
        ])
        ->assertSessionHasErrors(['email' => 'This email already has an account or an open invitation.']);

    $this->assertDatabaseMissing('staff_invitations', ['email' => $unitOwnerUser->email]);
    $this->assertDatabaseMissing('activity_log', ['event' => 'staff.invited']);
    Notification::assertNothingSent();
});

test('a partner invitation refuses an email belonging to a unit owner login', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $unitOwnerUser = User::factory()->unitOwner()->create();

    $this->actingAs($admin)
        ->post(route('admin.partners.invitations.store'), [
            'partner_name' => 'Andaman Stays',
            'code_prefix' => 'AS',
            'email' => strtoupper($unitOwnerUser->email),
        ])
        ->assertSessionHasErrors(['email' => 'The email has already been taken.']);

    $this->assertDatabaseMissing('partner_invitations', ['email' => $unitOwnerUser->email]);
    $this->assertDatabaseMissing(Partner::class, ['code_prefix' => 'AS']);
    $this->assertDatabaseMissing('activity_log', ['event' => 'partner.invited']);
    Notification::assertNothingSent();
});

test('a company portal login refuses an email belonging to a unit owner login', function () {
    Notification::fake();
    $property = unitOwnerProperty();
    $staff = User::factory()->for($property)->owner()->create();
    $unitOwnerUser = unitOwnerLogin(makeUnitOwner($property));
    $company = Company::factory()->for($property)->create();

    $result = app(SetCompanyPortalLogin::class)($staff, $company, $unitOwnerUser->email);

    expect($result->outcome)->toBe(PortalLoginOutcome::Refused);
    expect($result->refusal)->toBe(PortalLoginRefusal::OtherKindOfAccount);
    expect($result->refusal?->message())->toBe('This email belongs to another kind of estatell account.');
    $this->assertDatabaseMissing('company_users', ['company_id' => $company->id]);
    $this->assertDatabaseMissing('activity_log', ['event' => 'company.portal-login-set']);
    Notification::assertNothingSent();
});

test('a unit owner link gives no staff listing or go-live password refresh', function () {
    $property = unitOwnerProperty();
    $staff = User::factory()->for($property)->owner()->create();
    $user = unitOwnerLogin(makeUnitOwner($property));
    $user->forceFill([
        'must_change_password' => true,
        'temporary_password' => 'Kopi-7342-Meja',
        'temporary_password_expires_at' => now()->addDay(),
    ])->save();
    $passwordHash = $user->password;

    $this->actingAs($staff)->get(route('settings.staff.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page->has('staff', 1)->where('staff.0.id', $staff->id));

    expect(app(PendingCompanyUsers::class)->count($property))->toBe(0);
    expect(app(RefreshPendingTemporaryPasswords::class)($property, $staff))->toBe(['staff' => 0, 'companies' => 0]);
    expect($user->refresh()->password)->toBe($passwordHash);
});

test('a unit owner is ineligible for sales attribution even with a staff membership row', function () {
    $property = unitOwnerProperty();
    $staff = User::factory()->for($property)->create();
    $user = unitOwnerLogin(makeUnitOwner($property));
    $user->memberships()->create(['property_id' => $property->id]);
    $salesPeople = app(SalesPeople::class);

    expect(array_column($salesPeople->options($property), 'id'))->toBe([$staff->id]);
    expect($salesPeople->isAvailable($property, $user->id))->toBeFalse();
});

test('mail activity does not attribute a unit owner login to staff or another account kind', function () {
    $this->actingAs(User::factory()->unitOwner()->create());

    expect(app(MailActorResolver::class)->fromRequest())->toBe([
        'type' => MailActorType::System->value,
        'user_id' => null,
        'property_id' => null,
    ]);
});

test('a unit owner cannot get a staff documentation token', function () {
    $user = User::factory()->unitOwner()->create();

    $this->actingAs($user)->get('/docs/auth')->assertNotFound();
});
