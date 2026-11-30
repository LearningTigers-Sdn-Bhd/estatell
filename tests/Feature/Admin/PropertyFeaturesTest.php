<?php

use App\Enums\LockProvider;
use App\Enums\PlatformFeature;
use App\Enums\TransportMode;
use App\Features\ChannelManager;
use App\Features\DoorLocks;
use App\Features\EInvoicing;
use App\Features\Transportation;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

function updateFeature(Property $property, bool $active, string $feature = 'channel-manager'): string
{
    return route('admin.properties.features.update', ['property' => $property->code, 'feature' => $feature]);
}

test('a new property has the channel manager off', function () {
    expect(Feature::for(Property::factory()->create())->active(ChannelManager::class))->toBeFalse();
});

test('the stored scope and feature name are stable identifiers', function () {
    $property = Property::factory()->create();

    Feature::for($property)->activate(ChannelManager::class);

    expect(DB::table('features')->where('name', 'channel-manager')->value('scope'))->toBe("property:{$property->id}");
});

test('the default scope is the property in the URL or the staff user\'s property', function () {
    $staff = User::factory()->create();
    $other = Property::factory()->create();
    Feature::for($other)->activate(ChannelManager::class);

    Route::middleware('web')->get('/_scope/{property}', fn () => ['active' => Feature::active(ChannelManager::class)]);
    Route::middleware('web')->get('/_scope', fn () => ['active' => Feature::active(ChannelManager::class)]);

    $this->actingAs($staff)->get("/_scope/{$other->code}")->assertJson(['active' => true]);
    $this->actingAs($staff)->get('/_scope')->assertJson(['active' => false]);

    Feature::for($staff->property)->activate(ChannelManager::class);
    Feature::flushCache();

    $this->actingAs($staff)->get('/_scope')->assertJson(['active' => true]);
    $this->actingAs(User::factory()->admin()->create())->get('/_scope')->assertJson(['active' => false]);
});

test('the property page lists features with their state for that property only', function () {
    $property = Property::factory()->create();
    Feature::for(Property::factory()->create())->activate(ChannelManager::class);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.properties.features', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'features')
            ->missing('staff')
            ->has('features', count(PlatformFeature::cases()))
            ->where('features.0', [
                'feature' => 'channel-manager',
                'label' => 'Channel manager',
                'description' => 'Connect this property to a channel manager and sync OTAs.',
                'active' => false,
                'providers' => null,
                'providerOptions' => null,
            ])
        );
});

test('admins turn a feature on and off and each change is logged', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();

    $this->actingAs($admin)
        ->put(updateFeature($property, true), ['active' => true])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Channel manager turned on.']);

    expect(Feature::for($property)->active(ChannelManager::class))->toBeTrue();

    $this->actingAs($admin)->put(updateFeature($property, false), ['active' => false]);
    Feature::flushCache();

    expect(Feature::for($property)->active(ChannelManager::class))->toBeFalse()
        ->and(Activity::query()->orderBy('id')->pluck('event')->all())->toBe(['feature.activated', 'feature.deactivated'])
        ->and(Activity::query()->first()->causer->is($admin))->toBeTrue()
        ->and(Activity::query()->first()->subject->is($property))->toBeTrue()
        ->and(Activity::query()->first()->properties->get('feature'))->toBe('channel-manager');
});

test('admins turn e-invoicing on and off for a property', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();

    expect(Feature::for($property)->active(EInvoicing::class))->toBeFalse();

    $this->actingAs($admin)
        ->put(updateFeature($property, true, 'e-invoicing'), ['active' => true])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'E-invoicing turned on.']);

    expect(Feature::for($property)->active(EInvoicing::class))->toBeTrue();

    $this->actingAs($admin)
        ->put(updateFeature($property, false, 'e-invoicing'), ['active' => false])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'E-invoicing turned off.']);

    Feature::flushCache();
    expect(Feature::for($property)->active(EInvoicing::class))->toBeFalse();
});

test('setting the same value again writes no log entry', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();

    $this->actingAs($admin)->put(updateFeature($property, false), ['active' => false])->assertRedirect();

    expect(Activity::query()->count())->toBe(0);
});

test('staff get a 404 on the feature switch', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)
        ->put(updateFeature($staff->property, true), ['active' => true])
        ->assertNotFound();

    expect(Feature::for($staff->property)->active(ChannelManager::class))->toBeFalse();
});

test('admins without two-factor cannot change features', function () {
    config(['estatell.support_require_two_factor' => true]);
    $property = Property::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put(updateFeature($property, true), ['active' => true])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Two-factor required for this action.']);

    expect(Feature::for($property)->active(ChannelManager::class))->toBeFalse();
});

test('an unknown feature is a 404', function () {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->put(updateFeature(Property::factory()->create(), true, 'time-travel'), ['active' => true])
        ->assertNotFound();
});

test('active is required', function () {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->put(updateFeature(Property::factory()->create(), true), [])
        ->assertSessionHasErrors('active');
});

test('admins choose which lock providers Door locks uses, and an empty choice means both', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();
    $url = updateFeature($property, true, 'door-locks');

    $this->actingAs($admin)->put($url, ['active' => true, 'providers' => ['elock']])->assertRedirect();
    expect(DoorLocks::providers($property))->toBe([LockProvider::ELock]);

    $this->actingAs($admin)->put($url, ['active' => true, 'providers' => ['elock', 'ttlock']])->assertRedirect();
    expect(DoorLocks::providers($property))->toBe([LockProvider::TTLock, LockProvider::ELock]);

    $this->actingAs($admin)->put($url, ['active' => true])->assertRedirect();
    expect(DoorLocks::providers($property))->toBe([LockProvider::TTLock, LockProvider::ELock]);

    $this->actingAs($admin)->put($url, ['active' => true, 'providers' => ['ttlock']]);
    expect(Activity::query()->orderBy('id')->pluck('event')->all())->toBe(['feature.activated', 'feature.updated', 'feature.updated'])
        ->and(Activity::query()->orderBy('id')->first()->properties->get('providers'))->toBe(['elock']);

    $this->actingAs($admin)->put($url, ['active' => false])->assertRedirect();
    expect(DoorLocks::providers($property))->toBe([]);
});

test('an unknown or empty provider list is refused and the old value true still means both', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();
    $url = updateFeature($property, true, 'door-locks');

    $this->actingAs($admin)->put($url, ['active' => true, 'providers' => ['zigbee']])->assertSessionHasErrors('providers.0');
    $this->actingAs($admin)->put($url, ['active' => true, 'providers' => []])->assertSessionHasErrors('providers');
    expect(DoorLocks::providers($property))->toBe([]);

    Feature::for($property)->activate(DoorLocks::class);
    expect(DoorLocks::providers($property))->toBe([LockProvider::TTLock, LockProvider::ELock]);
});

test('the features list carries the chosen providers for Door locks only', function () {
    $property = Property::factory()->create();
    Feature::for($property)->activate(DoorLocks::class, ['elock']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.properties.features', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('features.0.providers', null)
            ->where('features.3.feature', 'door-locks')
            ->where('features.3.active', true)
            ->where('features.3.providers', ['elock'])
            ->where('features.3.providerOptions', [['value' => 'ttlock', 'label' => 'TTLock'], ['value' => 'elock', 'label' => 'eLock']]));
});

test('admins choose which modes Transportation uses, and an empty choice means both', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $property = Property::factory()->create();
    $url = updateFeature($property, true, 'transportation');

    $this->actingAs($admin)->put($url, ['active' => true, 'providers' => ['road']])->assertRedirect();
    expect(Transportation::modes($property))->toBe([TransportMode::Road])
        ->and(Transportation::allows($property, TransportMode::Boat))->toBeFalse();

    $this->actingAs($admin)->put($url, ['active' => true])->assertRedirect();
    expect(Transportation::modes($property))->toBe([TransportMode::Boat, TransportMode::Road])
        ->and(Activity::query()->orderBy('id')->pluck('event')->all())->toBe(['feature.activated', 'feature.updated'])
        ->and(Activity::query()->orderBy('id')->first()->properties->get('providers'))->toBe(['road']);

    $this->actingAs($admin)->put($url, ['active' => true, 'providers' => ['ttlock']])->assertSessionHasErrors('providers.0');

    $this->actingAs($admin)->put($url, ['active' => false])->assertRedirect();
    expect(Transportation::modes($property))->toBe([]);
});

test('the features list carries the chosen modes for Transportation', function () {
    $property = Property::factory()->create();
    Feature::for($property)->activate(Transportation::class, ['boat']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.properties.features', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('features.1.feature', 'transportation')
            ->where('features.1.active', true)
            ->where('features.1.providers', ['boat'])
            ->where('features.1.providerOptions', [['value' => 'boat', 'label' => 'Boats'], ['value' => 'road', 'label' => 'Land transfers']]));
});
