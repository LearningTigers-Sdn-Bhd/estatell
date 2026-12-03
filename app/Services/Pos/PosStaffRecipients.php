<?php

namespace App\Services\Pos;

use App\Enums\PermissionEnum;
use App\Models\Property;
use App\Models\User;
use App\Services\Staff\PropertyStaff;
use Illuminate\Support\Collection;

/**
 * Who to tell about POS money or tax work: the property's active staff holding a permission, and the platform admins.
 * Reads only.
 */
class PosStaffRecipients
{
    public function __construct(private PropertyStaff $propertyStaff) {}

    /**
     * @return Collection<int, User>
     */
    public function holding(Property $property, PermissionEnum $permission): Collection
    {
        return $this->propertyStaff->withPermission($property->id, $permission->value)
            ->merge(User::query()->where('is_admin', true)->whereNull('deactivated_at')->get());
    }
}
