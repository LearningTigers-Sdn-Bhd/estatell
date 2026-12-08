<?php

namespace App\Services\Group;

use App\Enums\PermissionEnum;
use App\Models\Property;
use App\Models\User;
use App\Services\Staff\GroupProperties;
use Illuminate\Database\Eloquent\Collection;

/**
 * Group › Reservations: which properties the user's role shows reservations of, and where it shows guest names. The
 * list itself is `GroupReservationList`. See docs/03-staff/05-group-mode.md#reservations.
 */
class GroupReservations
{
    public function __construct(private GroupProperties $groupProperties) {}

    /**
     * The properties whose role shows reservations, and for each whether it shows guest names.
     *
     * @param  Collection<int, Property>  $properties
     * @return array{0: Collection<int, Property>, 1: array<int, bool>, 2: list<string>}
     */
    public function scope(User $user, Collection $properties): array
    {
        $permissions = $this->groupProperties->permissionsFor($user, $properties, [PermissionEnum::ReservationsView, PermissionEnum::GuestsView]);
        $holds = fn (Property $property, PermissionEnum $permission): bool => in_array($permission->value, $permissions[$property->id] ?? [], true);
        $visible = $properties->filter(fn (Property $property): bool => $holds($property, PermissionEnum::ReservationsView))->values();
        $guests = $visible->mapWithKeys(fn (Property $property): array => [$property->id => $holds($property, PermissionEnum::GuestsView)])->all();
        $leftOut = array_values($properties->reject(fn (Property $property): bool => $visible->contains($property))->map(fn (Property $property): string => $property->name)->all());

        return [$visible, $guests, $leftOut];
    }
}
