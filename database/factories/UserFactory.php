<?php

namespace Database\Factories;

use App\Actions\Staff\SeedDefaultRoles;
use App\Enums\DefaultRoleEnum;
use App\Enums\PermissionEnum;
use App\Models\Partner;
use App\Models\Property;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'is_admin' => false,
            'property_id' => Property::factory(),
        ];
    }

    /**
     * Every staff user (one with a home property) gets a membership there, deactivated with the user, as
     * `AcceptStaffInvitation` and onboarding create one.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if ($user->property_id !== null) {
                $user->memberships()->firstOrCreate(
                    ['property_id' => $user->property_id],
                    ['deactivated_at' => $user->deactivated_at],
                );
            }
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * Indicate that the staff user is deactivated.
     */
    public function deactivated(): static
    {
        return $this->state(fn (array $attributes) => [
            'deactivated_at' => now(),
        ]);
    }

    /**
     * Indicate that the staff user signs in with a temp password and must set their own.
     */
    public function withTemporaryPassword(string $temporaryPassword = 'Kopi-7342-Meja'): static
    {
        return $this->state(fn (array $attributes) => [
            'password' => $temporaryPassword,
            'temporary_password' => $temporaryPassword,
            'temporary_password_expires_at' => now()->addDays(14),
            'must_change_password' => true,
        ]);
    }

    /**
     * Sign in on a new device without the emailed code, like staff an owner creates with a temp password.
     */
    public function withoutDeviceCheck(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_device_check' => false,
        ]);
    }

    /**
     * Indicate that the user is a platform admin.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_admin' => true,
            'property_id' => null,
        ]);
    }

    /**
     * Indicate that the user is a partner user: it belongs to a partner and to no property.
     */
    public function partner(?Partner $partner = null): static
    {
        return $this->state(fn (array $attributes) => [
            'partner_id' => $partner->id ?? Partner::factory(),
            'property_id' => null,
        ]);
    }

    /**
     * Indicate that the user is a company user (a portal login): no property, no partner, linked to companies.
     */
    public function companyUser(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_company_user' => true,
            'property_id' => null,
        ]);
    }

    /**
     * Indicate that the user is a unit owner login: no property, no partner, linked to unit owners.
     */
    public function unitOwner(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_unit_owner' => true,
            'property_id' => null,
        ]);
    }

    /**
     * Seed the property's default roles and give the user the Owner role.
     */
    public function owner(): static
    {
        return $this->withRole(DefaultRoleEnum::Owner);
    }

    /**
     * Seed the property's default roles and give the user one of them.
     */
    public function withRole(DefaultRoleEnum $defaultRole): static
    {
        return $this->afterCreating(function (User $user) use ($defaultRole): void {
            app(SeedDefaultRoles::class)($user->property);

            $previousTeamId = getPermissionsTeamId();
            setPermissionsTeamId($user->property_id);

            $user->assignRole(Role::query()->where('property_id', $user->property_id)->where('default_role', $defaultRole)->firstOrFail());

            setPermissionsTeamId($previousTeamId);
        });
    }

    /**
     * Give the user a custom role on its property that holds only these permissions.
     *
     * @param  list<PermissionEnum|string>  $permissions
     */
    public function withPermissions(array $permissions): static
    {
        return $this->afterCreating(function (User $user) use ($permissions): void {
            $role = Role::query()->create(['property_id' => $user->property_id, 'name' => 'Custom '.Str::lower(Str::random(8))]);

            $previousTeamId = getPermissionsTeamId();
            setPermissionsTeamId($user->property_id);

            $role->givePermissionTo(array_map(fn (PermissionEnum|string $permission): string => $permission instanceof PermissionEnum ? $permission->value : $permission, $permissions));
            $user->assignRole($role);

            setPermissionsTeamId($previousTeamId);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });
    }
}
