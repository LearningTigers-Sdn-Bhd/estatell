<?php

use App\Actions\Staff\CreateStaffWithTemporaryPassword;
use App\Models\PackagePrice;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\User;
use Database\Seeders\SukauGreenviewSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    User::factory()->admin()->create();
});

test('builds Sukau Greenview with its own logins, eight packages and bookings that match the sheets', function () {
    $this->seed(SukauGreenviewSeeder::class);

    $property = Property::query()->where('name', 'Sukau Greenview Lodge')->sole();
    $owner = User::query()->where('email', 'ree@sukaugreenviewtravel.com')->sole();
    $manager = User::query()->where('email', 'sukau_greenviewtravel@yahoo.com')->sole();
    setPermissionsTeamId($property->id);

    expect($owner->name)->toBe('Ree')
        ->and($owner->getRoleNames()->all())->toBe(['Owner'])
        ->and($manager->name)->toBe('Sukau Greenview Travel')
        ->and($manager->getRoleNames()->all())->toBe(['Manager'])
        ->and(User::query()->where('property_id', $property->id)->count())->toBe(2)
        ->and(RatePlan::query()->where('property_id', $property->id)->whereNull('archived_at')->count())->toBe(8)
        ->and(PackagePrice::query()->whereIn('rate_plan_id', RatePlan::query()->where('property_id', $property->id)->select('id'))->count())->toBe(139)
        ->and(PackageStay::query()->where('selling_property_id', $property->id)->count())->toBe(10);
});

test('gives both logins a generated temp password that must be changed at first sign-in', function () {
    $this->seed(SukauGreenviewSeeder::class);

    foreach (['ree@sukaugreenviewtravel.com', 'sukau_greenviewtravel@yahoo.com'] as $email) {
        $user = User::query()->where('email', $email)->sole();

        expect($user->must_change_password)->toBeTrue()
            ->and($user->temporary_password)->toBeString()->not->toBeEmpty()
            ->and(Hash::check($user->temporary_password, $user->password))->toBeTrue()
            ->and($user->temporary_password_expires_at->isFuture())->toBeTrue()
            ->and($user->temporary_password_expires_at->lessThanOrEqualTo(now()->addDays(CreateStaffWithTemporaryPassword::VALID_DAYS)))->toBeTrue();
    }

    $passwords = User::query()->whereIn('email', ['ree@sukaugreenviewtravel.com', 'sukau_greenviewtravel@yahoo.com'])->get()->pluck('temporary_password');

    expect($passwords->unique())->toHaveCount(2);
});

test('makes no test bookings in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('db:seed', ['--class' => SukauGreenviewSeeder::class, '--force' => true])->assertSuccessful();

    expect(PackageStay::query()->count())->toBe(0)
        ->and(RatePlan::query()->whereNull('archived_at')->where('name', 'like', 'SGL%')->count())->toBe(8);
});

test('refuses to create the lodge when a login email already has an account, and leaves nothing behind', function () {
    User::factory()->create(['email' => 'sukau_greenviewtravel@yahoo.com']);

    expect(fn () => $this->seed(SukauGreenviewSeeder::class))->toThrow(RuntimeException::class, 'sukau_greenviewtravel@yahoo.com already has an Estatell account.');
    expect(Property::query()->where('name', 'Sukau Greenview Lodge')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'ree@sukaugreenviewtravel.com')->exists())->toBeFalse();
});

test('a second run keeps the lodge, its logins and its bookings', function () {
    $this->seed(SukauGreenviewSeeder::class);
    $password = User::query()->where('email', 'ree@sukaugreenviewtravel.com')->sole()->password;

    $this->seed(SukauGreenviewSeeder::class);

    expect(Property::query()->where('name', 'Sukau Greenview Lodge')->count())->toBe(1)
        ->and(User::query()->where('email', 'ree@sukaugreenviewtravel.com')->sole()->password)->toBe($password)
        ->and(PackageStay::query()->count())->toBe(10);
});
