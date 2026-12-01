<?php

use App\Models\PosStaffPin;
use App\Models\PosTerminalDevice;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/PosTerminalSetup.php';

it('registers the browser as a terminal device with a signed HttpOnly cookie and stores only the hash', function () {
    $setup = nativePosSetup();

    $response = $this->actingAs($setup['manager'])->post(route('settings.pos.devices.store', $setup['property']->code), ['name' => 'Bar tablet', 'pos_outlet_id' => $setup['outlet']->id]);

    $device = PosTerminalDevice::query()->where('name', 'Bar tablet')->sole();
    $cookie = $response->getCookie(PosTerminalDevice::COOKIE, false);

    expect($cookie)->not->toBeNull()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($device->property_id)->toBe($setup['property']->id)
        ->and($device->pos_outlet_id)->toBe($setup['outlet']->id)
        ->and($device->device_token_hash)->toHaveLength(64)
        ->and(Activity::query()->where('event', 'pos.device_registered')->count())->toBe(1);

    // The manager who set the tablet up keeps back office access in this session.
    expect(session('pos_terminal_unlocked'))->toBeTrue();

    // The cookie value is encrypted, so it never equals the stored hash or the plain token.
    expect($cookie->getValue())->not->toBe($device->device_token_hash);
});

it('refuses to register a device for another property outlet', function () {
    $setup = nativePosSetup();
    $other = nativePosSetup();

    $response = $this->actingAs($setup['manager'])->post(route('settings.pos.devices.store', $setup['property']->code), ['name' => 'Sneaky', 'pos_outlet_id' => $other['outlet']->id]);

    expect($response->getSession()->get('inertia.flash_data.toast.type'))->toBe('error')
        ->and(PosTerminalDevice::query()->where('name', 'Sneaky')->exists())->toBeFalse()
        ->and($response->getCookie(PosTerminalDevice::COOKIE, false))->toBeNull();
});

it('needs pos.manage to register or revoke a device and to clear a PIN', function () {
    $setup = nativePosSetup();
    $code = $setup['property']->code;

    $this->actingAs($setup['cashier'])->post(route('settings.pos.devices.store', $code), ['name' => 'Till', 'pos_outlet_id' => $setup['outlet']->id])->assertForbidden();
    $this->actingAs($setup['cashier'])->post(route('settings.pos.devices.revoke', [$code, $setup['device']->id]))->assertForbidden();
    $this->actingAs($setup['cashier'])->post(route('settings.pos.staff-pins.revoke', [$code, $setup['manager']->id]))->assertForbidden();
});

it('revokes a device so its cookie stops working', function () {
    $setup = nativePosSetup();

    $response = $this->actingAs($setup['manager'])->post(route('settings.pos.devices.revoke', [$setup['property']->code, $setup['device']->id]));

    expect($response->getSession()->get('inertia.flash_data.toast.type'))->toBe('success')
        ->and($setup['device']->fresh()->revoked_at)->not->toBeNull();

    $again = $this->actingAs($setup['manager'])->post(route('settings.pos.devices.revoke', [$setup['property']->code, $setup['device']->id]));
    expect($again->getSession()->get('inertia.flash_data.toast.type'))->toBe('error');
});

it('answers 404 for a device or user of another property', function () {
    $setup = nativePosSetup();
    $other = nativePosSetup();
    $code = $setup['property']->code;

    $this->actingAs($setup['manager'])->post(route('settings.pos.devices.revoke', [$code, $other['device']->id]))->assertNotFound();
    $this->actingAs($setup['manager'])->post(route('settings.pos.staff-pins.revoke', [$code, $other['cashier']->id]))->assertNotFound();
    $this->actingAs($other['manager'])->post(route('settings.pos.devices.revoke', [$code, $setup['device']->id]))->assertNotFound();
});

it('clears a staff PIN from the settings route', function () {
    $setup = nativePosSetup();

    $this->actingAs($setup['manager'])->post(route('settings.pos.staff-pins.revoke', [$setup['property']->code, $setup['cashier']->id]));

    expect(PosStaffPin::query()->where('user_id', $setup['cashier']->id)->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'pos.pin_revoked')->count())->toBe(1);
});

it('shows an admin on a till the locked page with the option to remove it', function () {
    $setup = nativePosSetup();

    $this->actingAs(User::factory()->admin()->create())->withCookie(PosTerminalDevice::COOKIE, $setup['token'])
        ->get(route('admin.dashboard'))
        ->assertForbidden()
        ->assertInertia(fn ($page) => $page->component('terminal-locked')->where('canRemove', true)->where('terminalName', $setup['device']->name)->missing('leaveTerminalUrl'));
});

it('removes this till with the password, revoking it and dropping the cookie', function (string $who) {
    $setup = nativePosSetup();
    $user = $who === 'admin' ? User::factory()->admin()->create() : $setup['manager'];

    $this->actingAs($user)->withCookie(PosTerminalDevice::COOKIE, $setup['token'])
        ->delete(route('terminal-device.destroy'), ['password' => 'password'])
        ->assertRedirect(route('home.redirect'))
        ->assertCookieExpired(PosTerminalDevice::COOKIE);

    expect($setup['device']->fresh()->revoked_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'pos.device_revoked')->count())->toBe(1);
})->with(['admin', 'manager']);

it('keeps the till on a wrong password and says so on the locked page', function () {
    $setup = nativePosSetup();
    $this->actingAs($setup['manager'])->withCookie(PosTerminalDevice::COOKIE, $setup['token']);

    $this->from(route('dashboard', $setup['property']->code))
        ->delete(route('terminal-device.destroy'), ['password' => 'nope'])
        ->assertRedirect(route('dashboard', $setup['property']->code));

    $this->get(route('dashboard', $setup['property']->code))
        ->assertForbidden()
        ->assertInertia(fn ($page) => $page->component('terminal-locked')->where('errors.password', 'That password is not right.'));
    expect($setup['device']->fresh()->revoked_at)->toBeNull();
});

it('does not let a cashier or another property manager remove the till', function () {
    $setup = nativePosSetup();
    $other = nativePosSetup();

    foreach ([$setup['cashier'], $other['manager']] as $user) {
        $this->actingAs($user)->withCookie(PosTerminalDevice::COOKIE, $setup['token'])
            ->delete(route('terminal-device.destroy'), ['password' => 'password'])
            ->assertForbidden();
    }

    expect($setup['device']->fresh()->revoked_at)->toBeNull();
});

it('deletes a revoked till but not an active one', function () {
    $setup = nativePosSetup();
    $route = route('settings.pos.devices.destroy', [$setup['property']->code, $setup['device']->id]);

    $this->actingAs($setup['manager'])->delete($route);
    expect($setup['device']->fresh())->not->toBeNull();

    $setup['device']->forceFill(['revoked_at' => now()])->save();
    $this->actingAs($setup['manager'])->delete($route);

    expect($setup['device']->fresh())->toBeNull()
        ->and(Activity::query()->where('event', 'pos.device_removed')->count())->toBe(1);
});

it('needs pos.manage and the right property to delete a till', function () {
    $setup = nativePosSetup();
    $other = nativePosSetup();
    $setup['device']->forceFill(['revoked_at' => now()])->save();
    $code = $setup['property']->code;

    $this->actingAs($setup['cashier'])->delete(route('settings.pos.devices.destroy', [$code, $setup['device']->id]))->assertForbidden();
    $this->actingAs($setup['manager'])->delete(route('settings.pos.devices.destroy', [$code, $other['device']->id]))->assertNotFound();
});
