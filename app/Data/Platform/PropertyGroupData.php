<?php

namespace App\Data\Platform;

use App\Data\Shared\BadgeData;
use App\Models\Property;
use App\Models\PropertyGroup;
use Spatie\LaravelData\Data;

/**
 * One row of Admin › Property groups: the group, its properties by name and whether they share guests. See docs/03-staff/04-property-groups.md.
 */
class PropertyGroupData extends Data
{
    /**
     * @param  list<array{code: string, name: string, city: string|null, status: BadgeData}>  $properties
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $properties,
        public bool $shareGuestProfiles,
    ) {}

    /**
     * Expects `properties` loaded.
     */
    public static function fromModel(PropertyGroup $group): self
    {
        return new self(
            id: $group->id,
            name: $group->name,
            properties: array_values($group->properties
                ->sortBy(fn (Property $property): string => mb_strtolower($property->name))
                ->map(fn (Property $property): array => [
                    'code' => $property->code,
                    'name' => $property->name,
                    'city' => $property->city,
                    'status' => BadgeData::fromStatus($property->status),
                ])
                ->all()),
            shareGuestProfiles: $group->share_guest_profiles,
        );
    }
}
