<?php

use App\Enums\NotificationFeature;
use App\Features\ChannelManager;
use App\Models\Property;
use App\Models\PropertyMembership;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\NotificationFeatureOptions;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/InboxSetup.php';

beforeEach(function () {
    $this->property = Property::factory()->create();
    $this->featureOptions = app(NotificationFeatureOptions::class);
});

test('a feature shows when it is on and the role receives it', function () {
    $user = User::factory()->for($this->property)->withPermissions(['night-audit.receive-report', 'reservations.manage'])->create();
    Feature::for($this->property)->deactivate(ChannelManager::class);

    expect($this->featureOptions->availableFor($user))->toContain(NotificationFeature::NightAudit, NotificationFeature::CompanyPortal)
        ->not->toContain(NotificationFeature::ChannelManager, NotificationFeature::Pos, NotificationFeature::AccountAndSetup);

    Feature::for($this->property)->activate(ChannelManager::class);

    expect($this->featureOptions->availableFor($user))->toContain(NotificationFeature::ChannelManager);
});

test('a role without the permission does not get the feature', function () {
    $user = User::factory()->for($this->property)->withPermissions(['front-desk.view'])->create();

    expect($this->featureOptions->availableFor($user))->not->toContain(NotificationFeature::NightAudit, NotificationFeature::CompanyPortal);
});

test('the role at another of the user\'s properties counts', function () {
    $user = User::factory()->for($this->property)->withPermissions(['front-desk.view'])->create();
    $other = Property::factory()->create();
    PropertyMembership::factory()->create(['user_id' => $user->id, 'property_id' => $other->id]);
    $role = Role::query()->create(['property_id' => $other->id, 'name' => 'Night manager']);
    $previousTeamId = getPermissionsTeamId();
    setPermissionsTeamId($other->id);
    $role->givePermissionTo('night-audit.receive-report');
    $user->assignRole($role);
    setPermissionsTeamId($previousTeamId);

    expect($this->featureOptions->availableFor($user))->toContain(NotificationFeature::NightAudit);
});

test('types sent to one person count once received, and features without types never show', function () {
    $user = User::factory()->for($this->property)->create();

    expect($this->featureOptions->availableFor($user))->toBe([]);

    inboxRow($user, ['type' => 'onboarding_reminder', 'property_code' => $this->property->code]);

    expect($this->featureOptions->availableFor($user))->toBe([NotificationFeature::AccountAndSetup]);
});
