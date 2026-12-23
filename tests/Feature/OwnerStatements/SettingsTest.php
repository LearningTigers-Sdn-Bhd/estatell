<?php

use App\Actions\OwnerStatements\SetOtaCommission;
use App\Actions\OwnerStatements\SetOwnerDefaultShare;
use App\Enums\OwnerRevenueBase;
use App\Enums\PermissionEnum;
use App\Features\UnitOwners;
use App\Models\BookingSource;
use App\Models\OwnerStatement;
use App\Models\Room;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

beforeEach(function () {
    $this->withoutVite();
});

test('staff save the revenue base and default share independently and issued figures stay frozen', function () {
    $property = statementProperty();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1');
    $contract = $room->ownerContracts()->sole();
    $statement = issueStatementFor($owner, '2026-09');
    $snapshot = $statement->refresh()->snapshot;
    $url = route('settings.unit-owners.statements.update', ['property' => $property]);

    $this->actingAs($staff)->put($url, ['revenue_base' => 'after_ota'])
        ->assertRedirect()->assertInertiaFlash('toast.type', 'success');
    expect($property->settings()->sole()->owner_default_share_percent)->toBe('70.00');

    $this->put($url, ['default_share_percent' => '62.5'])
        ->assertRedirect()->assertInertiaFlash('toast.type', 'success');

    $this->get(route('settings.unit-owners.configuration', ['property' => $property]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.revenueBase', 'after_ota')
            ->where('settings.defaultSharePercent', '62.50'));

    $this->get(route('settings.unit-owners.index', ['property' => $property]))
        ->assertInertia(fn (Assert $page) => $page->where('defaultShare', '62.50')
            ->where('owners.0.units.0.sharePercent', '70.00'));

    expect($property->settings()->sole()->owner_revenue_base)->toBe(OwnerRevenueBase::AfterOta);
    expect($property->settings()->sole()->owner_default_share_percent)->toBe('62.50');
    expect($contract->refresh()->owner_share_percent)->toBe('70.00');
    expect($statement->refresh()->snapshot)->toBe($snapshot);
    expect(Activity::forSubject($property)->where('event', 'owner-statement.base-set')->sole()->getProperty('owner_revenue_base'))->toBe('after_ota');
    expect(Activity::forSubject($property)->where('event', 'owner-statement.default-share-set')->sole()->getProperty('owner_default_share_percent'))->toBe('62.50');
});

test('the configuration page shows an example split with the saved settings', function () {
    $property = statementProperty();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::SettingsManage])->create();
    makeOtaSource($property, '15.00');
    $page = route('settings.unit-owners.configuration', ['property' => $property]);
    $save = route('settings.unit-owners.statements.update', ['property' => $property]);

    $this->actingAs($staff)->get($page)->assertInertia(fn (Assert $page) => $page
        ->where('settings.example.sourceName', null)
        ->where('settings.example.commission', '0.00')
        ->where('settings.example.net', '900.00')
        ->where('settings.example.ownerAmount', '630.00')
        ->where('settings.example.operatorAmount', '270.00'));

    $this->put($save, ['revenue_base' => 'after_ota', 'default_share_percent' => '62.55']);

    $this->get($page)->assertInertia(fn (Assert $page) => $page
        ->where('settings.example.commission', '150.00')
        ->where('settings.example.net', '750.00')
        ->where('settings.example.ownerAmount', '469.13')
        ->where('settings.example.operatorAmount', '280.87'));
});

test('invalid statement settings are refused without writing or logging', function () {
    $property = statementProperty();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $url = route('settings.unit-owners.statements.update', ['property' => $property]);

    $this->actingAs($staff)->put($url, [])->assertSessionHasErrors(['revenue_base', 'default_share_percent']);
    $this->put($url, ['revenue_base' => 'other'])->assertSessionHasErrors('revenue_base');
    $this->put($url, ['revenue_base' => 'after_ota', 'default_share_percent' => '62.501'])
        ->assertSessionHasErrors('default_share_percent');

    expect(app(SetOwnerDefaultShare::class)($staff, $property, '100.01'))->toBeFalse();
    expect($property->settings()->sole()->owner_revenue_base)->toBe(OwnerRevenueBase::BeforeOta);
    expect($property->settings()->sole()->owner_default_share_percent)->toBe('70.00');
    expect(Activity::forSubject($property)->where('event', 'like', 'owner-statement.%')->exists())->toBeFalse();
});

test('staff can only save and see their own OTA source commissions', function () {
    $property = statementProperty();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $ota = makeOtaSource($property, '15.00');
    $otherOta = makeOtaSource(statementProperty(), '18.00');
    $direct = BookingSource::factory()->for($property)->create();

    $this->actingAs($staff);
    $url = route('settings.unit-owners.ota-commission.update', ['property' => $property, 'bookingSource' => $ota]);
    $this->put($url, ['percent' => '-0.01'])->assertSessionHasErrors('percent');
    $this->put($url, ['percent' => '100'])->assertRedirect()->assertInertiaFlash('toast.type', 'success');
    $this->put(route('settings.unit-owners.ota-commission.update', ['property' => $property, 'bookingSource' => $direct]), ['percent' => '9.75'])
        ->assertRedirect()->assertInertiaFlash('toast.type', 'error');
    $this->put(route('settings.unit-owners.ota-commission.update', ['property' => $property, 'bookingSource' => $otherOta]), ['percent' => '9.75'])
        ->assertNotFound();

    expect(app(SetOtaCommission::class)($staff, $property, $otherOta, '9.75'))->toBeFalse();
    expect($ota->refresh()->ota_commission_percent)->toBe('100.00');
    expect($direct->refresh()->ota_commission_percent)->toBe('0.00');
    expect($otherOta->refresh()->ota_commission_percent)->toBe('18.00');
    expect(Activity::query()->where('event', 'owner-statement.ota-commission-set')->sole()->getProperty('ota_commission_percent'))->toBe('100.00');

    $this->get(route('settings.unit-owners.configuration', ['property' => $property]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('settings.otaSources', 1)
            ->where('settings.otaSources.0.id', $ota->id)
            ->where('settings.otaSources.0.percent', '100.00'));
});

test('staff can correct a share when statements fall outside the ownership months or belong to a different owner', function () {
    $property = statementProperty();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $owner = makeUnitOwner($property);
    $otherOwner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1', '2026-08-15', '2026-08-29');
    $contract = $room->ownerContracts()->sole();
    issueStatementFor($owner, '2026-07');
    issueStatementFor($owner, '2026-09');
    issueStatementFor($otherOwner, '2026-08');
    $params = ['property' => $property, 'contract' => $contract];
    $url = route('settings.unit-owners.units.share', [...$params, 'unitOwner' => $owner]);

    $this->actingAs($staff)->put(route('settings.unit-owners.units.share', [...$params, 'unitOwner' => $otherOwner]), ['share' => '90'])
        ->assertNotFound();
    $this->put($url, ['share' => '100.01'])->assertSessionHasErrors('share');
    $this->put($url, ['share' => '0'])->assertRedirect()->assertInertiaFlash('toast.type', 'success');

    expect($contract->refresh()->owner_share_percent)->toBe('0.00');
    expect(Activity::forSubject($owner)->where('event', 'owner-statement.ownership-share-set')->sole()->getProperty('owner_share_percent'))
        ->toBe('0.00');
});

test('an overlapping issued or superseded statement locks the share for the entire ownership', function (string $status, string $startsOn, ?string $endsOn, string $month) {
    $property = statementProperty();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $owner = makeUnitOwner($property);
    $room = makeOwnedRoom($property, $owner, 'A-1', $startsOn, $endsOn);
    $contract = $room->ownerContracts()->sole();
    $factory = OwnerStatement::factory()->for($owner);
    ($status === 'superseded' ? $factory->superseded() : $factory)->create(['month' => $month]);
    $url = route('settings.unit-owners.units.share', ['property' => $property, 'unitOwner' => $owner, 'contract' => $contract]);

    $message = 'A statement already uses this share. End the ownership and add the unit again with the new share.';
    $this->actingAs($staff)->put($url, ['share' => '90'])
        ->assertRedirect()->assertInertiaFlash('toast.message', $message)->assertSessionHasErrors(['share' => $message]);

    expect($contract->refresh()->owner_share_percent)->toBe('70.00');
    expect(Activity::forSubject($owner)->where('event', 'owner-statement.ownership-share-set')->exists())->toBeFalse();
})->with([
    'partial first month of an open ownership' => ['issued', '2026-09-30', null, '2026-09-01'],
    'partial last month of a past ownership' => ['superseded', '2026-08-05', '2026-09-01', '2026-09-01'],
]);

test('assigning a room requires an explicit share', function () {
    $property = statementProperty();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $owner = makeUnitOwner($property);
    $room = Room::factory()->for($property)->create();
    $url = route('settings.unit-owners.units.store', ['property' => $property, 'unitOwner' => $owner]);

    $this->actingAs($staff)->post($url, ['room_id' => $room->id, 'starts_on' => '2026-10-14'])
        ->assertSessionHasErrors('share');

    expect($room->ownerContracts()->exists())->toBeFalse();
});

test('settings writes require settings manage and the unit owners feature', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    $contract = makeOwnedRoom($property, $owner, 'A-1')->ownerContracts()->sole();
    $source = makeOtaSource($property, '15.00');
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::OwnerStatementsManage])->create();
    $manager = User::factory()->for($property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $params = ['property' => $property];
    $routes = [
        route('settings.unit-owners.statements.update', $params) => ['revenue_base' => 'after_ota'],
        route('settings.unit-owners.ota-commission.update', [...$params, 'bookingSource' => $source]) => ['percent' => '20'],
        route('settings.unit-owners.units.share', [...$params, 'unitOwner' => $owner, 'contract' => $contract]) => ['share' => '90'],
    ];

    foreach ($routes as $url => $data) {
        $this->actingAs($staff)->put($url, $data)->assertForbidden();
    }

    Feature::for($property)->deactivate(UnitOwners::class);
    foreach ($routes as $url => $data) {
        $this->actingAs($manager)->put($url, $data)->assertNotFound();
    }
});
