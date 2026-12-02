<?php

use App\Actions\UnitOwners\CreateUnitOwner;
use App\Actions\UnitOwners\SetUnitOwnerLogin;
use App\Enums\PermissionEnum;
use App\Enums\UnitOwnerLinkStatus;
use App\Enums\UnitOwnerLoginRefusal;
use App\Models\Partner;
use App\Models\PartnerInvitation;
use App\Models\StaffInvitation;
use App\Models\UnitOwnerUser;
use App\Models\User;
use App\Notifications\UnitOwnerLinkInvitation;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/UnitOwnerWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = unitOwnerProperty();
    $this->staff = User::factory()->for($this->property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $this->url = route('settings.unit-owners.index', ['property' => $this->property]);
    $this->actingAs($this->staff);
});

test('a new email creates a verified unit owner login and the password is available only in the recent sign-in message', function () {
    $this->post($this->url, unitOwnerPayload(['name' => 'Maple Suites', 'login_email' => ' Maple@Example.com ']))
        ->assertRedirect($this->url)->assertSessionHasNoErrors();

    $unitOwner = $this->property->unitOwners()->sole();
    $link = $unitOwner->openLink()->sole();
    $user = $link->user;
    $password = $user->temporary_password;

    expect($link->status)->toBe(UnitOwnerLinkStatus::Active)
        ->and($link->accepted_at)->not->toBeNull()
        ->and($user->only(['name', 'email', 'property_id', 'is_unit_owner', 'must_change_password']))->toBe([
            'name' => 'Maple Suites', 'email' => 'maple@example.com', 'property_id' => null,
            'is_unit_owner' => true, 'must_change_password' => true,
        ])
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check($password, $user->password))->toBeTrue();

    $this->get($this->url)->assertDontSee($password)
        ->assertInertia(fn (Assert $page) => $page->where('owners.0.canCopyMessage', true));
    $this->postJson("$this->url/$unitOwner->id/login/message")->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('count', 1)
        ->assertSee($password);
    $otherStaff = User::factory()->for($this->property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $this->actingAs($otherStaff)->postJson("$this->url/$unitOwner->id/login/message")->assertJsonPath('count', 0);

    $this->travel(5)->minutes();
    $this->actingAs($this->staff)->postJson("$this->url/$unitOwner->id/login/message")->assertJsonPath('count', 0);

    $logs = Activity::forSubject($unitOwner)->get();
    expect($logs->toJson())->not->toContain($password);
});

test('a newly created login on edit uses the updated unit owner name', function () {
    $unitOwner = makeUnitOwner($this->property);
    $this->put("$this->url/$unitOwner->id", unitOwnerPayload(['name' => 'Maple Suites', 'login_email' => 'maple@example.com']))
        ->assertRedirect($this->url)->assertSessionHasNoErrors();
    expect($unitOwner->refresh()->openLink->user->name)->toBe('Maple Suites');
});

test('the sign-in message is withheld when the temporary password has expired', function () {
    $this->post($this->url, unitOwnerPayload(['name' => 'Maple Suites', 'login_email' => 'maple@example.com']))->assertRedirect($this->url);
    $unitOwner = $this->property->unitOwners()->sole();
    $unitOwner->openLink->user->forceFill(['temporary_password_expires_at' => now()->subMinute()])->save();

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('owners.0.canCopyMessage', false));
    $this->postJson("$this->url/$unitOwner->id/login/message")->assertJsonPath('count', 0);
});

test('an empty login is allowed, an unchanged email preserves its link and clearing it revokes only that link', function () {
    $this->post($this->url, unitOwnerPayload(['name' => 'Maple Suites']))->assertRedirect($this->url);
    $unitOwner = $this->property->unitOwners()->sole();
    expect($unitOwner->openLink)->toBeNull();

    $user = unitOwnerLogin($unitOwner);
    $link = $unitOwner->openLink()->sole();

    $this->put("$this->url/$unitOwner->id", unitOwnerPayload(['name' => $unitOwner->name, 'login_email' => strtoupper($user->email)]))
        ->assertRedirect($this->url)->assertSessionHasNoErrors();
    expect($unitOwner->links()->sole()->id)->toBe($link->id)
        ->and(Activity::forSubject($unitOwner)->where('event', 'unit-owner.login-set')->exists())->toBeFalse();
    $this->put("$this->url/$unitOwner->id", unitOwnerPayload(['name' => $unitOwner->name, 'login_email' => '']))
        ->assertRedirect($this->url)->assertSessionHasNoErrors();

    expect($link->refresh()->status)->toBe(UnitOwnerLinkStatus::Revoked)
        ->and($link->revoked_at)->not->toBeNull()
        ->and($user->refresh()->deactivated_at)->toBeNull()
        ->and(Activity::forSubject($unitOwner)->where('event', 'unit-owner.login-removed')->exists())->toBeTrue();
});

test('an existing unit owner login receives a pending link and resend has a five minute cooldown', function () {
    Notification::fake();
    $otherProperty = unitOwnerProperty();
    $user = unitOwnerLogin(makeUnitOwner($otherProperty));

    $this->post($this->url, unitOwnerPayload(['name' => 'Maple Suites', 'login_email' => $user->email]))->assertRedirect($this->url);
    $unitOwner = $this->property->unitOwners()->sole();
    $link = $unitOwner->openLink()->sole();
    expect($link->status)->toBe(UnitOwnerLinkStatus::Pending)
        ->and($link->accepted_at)->toBeNull()
        ->and($link->last_sent_at)->not->toBeNull();
    Notification::assertSentTo($user, UnitOwnerLinkInvitation::class, fn ($notification, $channels) => $notification->unitOwnerUserId === $link->id && $channels === ['mail', 'database']);

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('owners.0.loginStatus.label', 'Waiting to accept')
        ->where('owners.0.canResend', true)->where('owners.0.canCopyMessage', false));
    $this->post("$this->url/$unitOwner->id/login/resend")->assertInertiaFlash('toast.type', 'error');
    expect(Activity::forSubject($unitOwner)->where('event', 'unit-owner.login-resent')->exists())->toBeFalse();
    Notification::assertSentToTimes($user, UnitOwnerLinkInvitation::class, 1);

    $this->travel(5)->minutes();
    $this->post("$this->url/$unitOwner->id/login/resend")->assertInertiaFlash('toast.type', 'success');

    Notification::assertSentToTimes($user, UnitOwnerLinkInvitation::class, 2);
    expect($link->refresh()->last_sent_at->equalTo(now()))->toBeTrue()
        ->and(Activity::forSubject($unitOwner)->where('event', 'unit-owner.login-resent')->exists())->toBeTrue();
});

test('forbidden emails reject creation and direct invocation also rolls back', function (string $kind, UnitOwnerLoginRefusal $refusal) {
    $email = 'existing@example.com';

    match ($kind) {
        'staff' => User::factory()->for($this->property)->create(['email' => $email]),
        'admin' => User::factory()->admin()->create(['email' => $email]),
        'partner' => User::factory()->partner(Partner::factory()->create())->create(['email' => $email]),
        'company' => User::factory()->companyUser()->create(['email' => $email]),
        'staff invitation' => StaffInvitation::factory()->for($this->property)->create(['email' => $email]),
        'partner invitation' => PartnerInvitation::factory()->create(['email' => $email]),
        'deactivated' => User::factory()->unitOwner()->create(['email' => $email, 'deactivated_at' => now()]),
        'taken' => unitOwnerLogin(makeUnitOwner($this->property))->forceFill(['email' => $email])->save(),
    };

    $numUnitOwners = $this->property->unitOwners()->count();
    $numLinks = UnitOwnerUser::query()->count();
    $numUsers = User::query()->count();
    $numLogs = Activity::query()->count();

    $response = $this->from($this->url)->post($this->url, unitOwnerPayload(['name' => 'Maple Suites', 'login_email' => $email]));
    $response->assertSessionHasErrors(['login_email' => $refusal->message()])->assertInertiaFlash('toast.type', 'error');

    $result = app(CreateUnitOwner::class)($this->staff, $this->property, unitOwnerPayload(), $email);
    expect($result->refusal)->toBe($refusal)
        ->and($this->property->unitOwners()->count())->toBe($numUnitOwners)
        ->and(UnitOwnerUser::query()->count())->toBe($numLinks)
        ->and(User::query()->count())->toBe($numUsers)
        ->and(Activity::query()->count())->toBe($numLogs);
})->with([
    ['staff', UnitOwnerLoginRefusal::OtherKindOfAccount],
    ['admin', UnitOwnerLoginRefusal::OtherKindOfAccount],
    ['partner', UnitOwnerLoginRefusal::OtherKindOfAccount],
    ['company', UnitOwnerLoginRefusal::OtherKindOfAccount],
    ['staff invitation', UnitOwnerLoginRefusal::OtherKindOfAccount],
    ['partner invitation', UnitOwnerLoginRefusal::OtherKindOfAccount],
    ['deactivated', UnitOwnerLoginRefusal::NotAvailable],
    ['taken', UnitOwnerLoginRefusal::TakenByOtherOwner],
]);

test('an archived unit owner refuses a login change and keeps the record intact', function () {
    $unitOwner = makeUnitOwner($this->property, ['archived_at' => now()]);
    $refusal = UnitOwnerLoginRefusal::OwnerArchived;

    $this->put("$this->url/$unitOwner->id", unitOwnerPayload(['name' => 'Maple Suites', 'login_email' => 'maple@example.com']))
        ->assertSessionHasErrors(['login_email' => $refusal->message()])
        ->assertInertiaFlash('toast.type', 'error');

    $result = app(SetUnitOwnerLogin::class)($this->staff, $unitOwner, 'maple@example.com');
    expect($result->refusal)->toBe($refusal)->and($unitOwner->refresh()->name)->not->toBe('Maple Suites')
        ->and($unitOwner->links()->exists())->toBeFalse()
        ->and(Activity::forSubject($unitOwner)->exists())->toBeFalse();
});

test('reset makes a new temp password for an unused login, logs it without the password, and refuses a used login', function () {
    $this->post($this->url, unitOwnerPayload(['name' => 'Maple Suites', 'login_email' => 'maple@example.com']))->assertRedirect($this->url);
    $unitOwner = $this->property->unitOwners()->sole();
    $user = $unitOwner->openLink()->sole()->user;
    $old = $user->temporary_password;

    $this->post("$this->url/$unitOwner->id/login/reset")->assertRedirect($this->url);

    $user->refresh();
    expect($user->temporary_password)->not->toBe($old)
        ->and(Hash::check($user->temporary_password, $user->password))->toBeTrue();
    $this->postJson("$this->url/$unitOwner->id/login/message")->assertOk()->assertJsonPath('count', 1);

    $log = Activity::query()->where('event', 'unit-owner.temp-password-reset')->sole();
    expect($log->properties->toJson())->not->toContain($user->temporary_password);

    $user->forceFill(['must_change_password' => false])->save();
    $this->post("$this->url/$unitOwner->id/login/reset")->assertRedirect($this->url);
    expect(Activity::query()->where('event', 'unit-owner.temp-password-reset')->count())->toBe(1);
});

test('reset refuses a login that has only a pending link at this property', function () {
    $other = unitOwnerProperty();
    $user = unitOwnerLogin(makeUnitOwner($other));
    $user->forceFill(['must_change_password' => true, 'temporary_password' => 'old-pass', 'temporary_password_expires_at' => now()->addDay()])->save();
    $mine = makeUnitOwner($this->property);
    UnitOwnerUser::factory()->for($mine)->pending()->state(['user_id' => $user->id])->create();
    $user->unitOwnerLinks()->where('property_id', $other->id)->update(['status' => 'revoked', 'revoked_at' => now()]);

    $this->post("$this->url/$mine->id/login/reset")->assertRedirect($this->url);

    expect($user->refresh()->temporary_password)->toBe('old-pass');
});

test('the row offers a reset only for an active login that still has its temp password', function () {
    $this->post($this->url, unitOwnerPayload(['name' => 'Maple Suites', 'login_email' => 'maple@example.com']))->assertRedirect($this->url);
    $user = $this->property->unitOwners()->sole()->openLink()->sole()->user;

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('owners.0.canReset', true));

    $user->forceFill(['must_change_password' => false])->save();

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->where('owners.0.canReset', false));
});
