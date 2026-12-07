<?php

use App\Models\PackagePrice;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\User;
use Database\Seeders\SukauGreenviewSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    User::factory()->admin()->create();
    config(['seeding.sukau_owner_password' => 'owner-secret-2026', 'seeding.sukau_manager_password' => 'manager-secret-2026']);
});

test('builds Sukau Greenview with its own logins, eight packages and bookings that match the sheets', function () {
    $this->seed(SukauGreenviewSeeder::class);

    $property = Property::query()->where('name', 'Sukau Greenview Lodge')->sole();
    $owner = User::query()->where('email', 'ree@sukaugreenviewtravel.com')->sole();
    $manager = User::query()->where('email', 'sukau_greenviewtravel@yahoo.com')->sole();
    setPermissionsTeamId($property->id);

    expect($owner->name)->toBe('Ree')
        ->and(Hash::check('owner-secret-2026', $owner->password))->toBeTrue()
        ->and($owner->getRoleNames()->all())->toBe(['Owner'])
        ->and($manager->name)->toBe('Sukau Greenview Travel')
        ->and(Hash::check('manager-secret-2026', $manager->password))->toBeTrue()
        ->and($manager->getRoleNames()->all())->toBe(['Manager'])
        ->and(User::query()->where('property_id', $property->id)->count())->toBe(2)
        ->and(RatePlan::query()->where('property_id', $property->id)->whereNull('archived_at')->count())->toBe(8)
        ->and(PackagePrice::query()->whereIn('rate_plan_id', RatePlan::query()->where('property_id', $property->id)->select('id'))->count())->toBe(139)
        ->and(PackageStay::query()->where('selling_property_id', $property->id)->count())->toBe(10);
});

test('makes no test bookings in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--class' => SukauGreenviewSeeder::class, '--force' => true])->assertSuccessful();

    expect(PackageStay::query()->count())->toBe(0)
        ->and(RatePlan::query()->whereNull('archived_at')->where('name', 'like', 'SGL%')->count())->toBe(8);
});

test('refuses to create the lodge without both passwords', function () {
    config(['seeding.sukau_manager_password' => null]);

    $this->seed(SukauGreenviewSeeder::class);
})->throws(RuntimeException::class, 'Set SUKAU_OWNER_PASSWORD and SUKAU_MANAGER_PASSWORD');

test('a second run keeps the lodge, its logins and its bookings', function () {
    $this->seed(SukauGreenviewSeeder::class);
    config(['seeding.sukau_owner_password' => 'different-password']);

    $this->seed(SukauGreenviewSeeder::class);

    expect(Property::query()->where('name', 'Sukau Greenview Lodge')->count())->toBe(1)
        ->and(Hash::check('owner-secret-2026', User::query()->where('email', 'ree@sukaugreenviewtravel.com')->sole()->password))->toBeTrue()
        ->and(PackageStay::query()->count())->toBe(10);
});
