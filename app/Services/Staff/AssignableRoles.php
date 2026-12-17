<?php

namespace App\Services\Staff;

use App\Enums\DefaultRoleEnum;
use App\Models\Property;
use App\Models\Role;
use App\Models\User;
use App\Services\Platform\Impersonation;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which roles a staff user may give to others. Only Owners may give the Owner role, and support never
 * gives it while viewing the property as an Owner.
 * Reads the user's roles for the current permission team, which EnsurePropertyAccess sets.
 */
class AssignableRoles
{
    public function __construct(private Impersonation $impersonation) {}

    /**
     * @return Collection<int, Role>
     */
    public function for(Property $property, User $user): Collection
    {
        return Role::query()
            ->where('property_id', $property->id)
            ->when(! $this->isOwner($user) || $this->impersonation->isActive(), fn ($query) => $query->where(
                fn ($query) => $query->whereNull('default_role')->orWhere('default_role', '!=', DefaultRoleEnum::Owner),
            ))
            ->orderByRaw('default_role IS NULL')
            ->orderBy('id')
            ->get();
    }

    public function isOwner(User $user): bool
    {
        return $user->roles->contains(fn (Role $role): bool => $role->default_role === DefaultRoleEnum::Owner);
    }
}
