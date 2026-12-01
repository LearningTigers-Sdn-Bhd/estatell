<?php

namespace App\Services\Pos;

use App\Enums\PermissionEnum;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who to tell about POS money or tax work: the property's active staff holding a permission, and the platform admins.
 * Reads only.
 */
class PosStaffRecipients
{
    public function __construct(private PosPinPolicy $policy) {}

    /**
     * @return Collection<int, User>
     */
    public function holding(Property $property, PermissionEnum $permission): Collection
    {
        return User::query()
            ->where(fn ($query) => $query->where('property_id', $property->id)->orWhere('is_admin', true))
            ->whereNull('deactivated_at')
            ->get()
            ->filter(fn (User $user): bool => $user->is_admin || $this->policy->withTeam($user, fn (): bool => $user->unsetRelation('roles')->unsetRelation('permissions')->checkPermissionTo($permission->value)))
            ->values();
    }
}
