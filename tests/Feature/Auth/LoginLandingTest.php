<?php

use App\Enums\PermissionEnum;
use App\Models\Property;
use App\Models\User;

require_once __DIR__.'/../Support/GuestRequestSetup.php';

/**
 * Signs the user in through the login form, so the stored intended URL is used.
 */
function signInThroughForm(User $user): void
{
    test()->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();
}

it('sends staff home when the saved page needs a permission they lack', function () {
    $property = Property::factory()->create();
    $staff = User::factory()->for($property)->withPermissions([])->withoutDeviceCheck()->create();
    $page = route('guest-requests.index', $property);

    $this->get($page)->assertRedirect(route('login'));
    signInThroughForm($staff);

    $this->get($page)
        ->assertRedirect(route('home.redirect'))
        ->assertInertiaFlash('toast.type', 'info');
});

it('sends staff home when the saved page is hidden from them', function () {
    $staff = User::factory()->for(Property::factory())->withoutDeviceCheck()->create();

    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    signInThroughForm($staff);

    $this->get(route('admin.dashboard'))->assertRedirect(route('home.redirect'));
});

it('opens the saved page when the user may open it', function () {
    ['property' => $property] = guestRequestSetup();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::GuestRequestsView])->withoutDeviceCheck()->create();
    $page = route('guest-requests.index', $property);

    $this->get($page)->assertRedirect(route('login'));
    signInThroughForm($staff);

    $this->get($page)->assertOk();
});

it('shows the error page for a refused page after the first one', function () {
    $property = Property::factory()->create();
    $staff = User::factory()->for($property)->withPermissions([])->withoutDeviceCheck()->create();
    $page = route('guest-requests.index', $property);

    $this->get($page);
    signInThroughForm($staff);
    $this->get(route('home.redirect'));

    $this->get($page)->assertForbidden();
});
