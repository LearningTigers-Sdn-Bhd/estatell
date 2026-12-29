<?php

namespace App\Actions\Platform;

use App\Models\PropertyGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdatePropertyGroup
{
    public function __construct(
        private readonly RenamePropertyGroup $renamePropertyGroup,
        private readonly SetGuestSharing $setGuestSharing,
    ) {}

    /**
     * Save Group settings: the name and guest sharing together. Each is logged only when it changed.
     */
    public function __invoke(User $admin, PropertyGroup $group, string $name, bool $shareGuestProfiles): void
    {
        DB::transaction(function () use ($admin, $group, $name, $shareGuestProfiles): void {
            if (trim($name) !== $group->name) {
                ($this->renamePropertyGroup)($admin, $group, $name);
            }

            ($this->setGuestSharing)($admin, $group, $shareGuestProfiles);
        });
    }
}
