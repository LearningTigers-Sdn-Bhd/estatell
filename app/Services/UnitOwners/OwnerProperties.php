<?php

namespace App\Services\UnitOwners;

use App\Data\UnitOwners\OwnerInvitationData;
use App\Data\UnitOwners\OwnerPropertyData;
use App\Data\UnitOwners\OwnerUnitData;
use App\Enums\PropertyStatus;
use App\Enums\SellUnit;
use App\Enums\UnitOwnerLinkStatus;
use App\Features\UnitOwners;
use App\Models\Property;
use App\Models\RoomOwnerContract;
use App\Models\UnitOwnerUser;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Pennant\Feature;

class OwnerProperties
{
    public function __construct(
        private CurrentBusinessDate $businessDate,
        private OwnerDashboardStats $dashboardStats,
    ) {}

    /** @return Collection<int, UnitOwnerUser> */
    public function activeLinks(User $user, ?int $exceptPropertyId = null): Collection
    {
        $links = $this->links($user)
            ->where('status', UnitOwnerLinkStatus::Active->value)
            ->when($exceptPropertyId !== null, fn ($query) => $query->where('property_id', '<>', $exceptPropertyId))
            ->whereHas('property', fn ($query) => $query->where('status', PropertyStatus::Live->value))
            ->with('unitOwner', 'property.media', 'property.settings')
            ->get();

        if ($links->isEmpty()) {
            return $links;
        }

        Feature::for($links->map(fn (UnitOwnerUser $link): Property => $link->property)->all())->load(UnitOwners::class);

        return $links
            ->filter(fn (UnitOwnerUser $link): bool => Feature::for($link->property)->active(UnitOwners::class))
            ->sortBy(fn (UnitOwnerUser $link): string => mb_strtolower($link->property->name))
            ->values();
    }

    /** @return list<OwnerInvitationData> */
    public function invitations(User $user): array
    {
        $links = $this->links($user)
            ->where('status', UnitOwnerLinkStatus::Pending->value)
            ->whereHas('property', fn ($query) => $query->where('status', PropertyStatus::Live->value))
            ->whereHas('unitOwner', fn ($query) => $query->whereNull('archived_at')->whereColumn('unit_owners.property_id', 'unit_owner_users.property_id'))
            ->with('unitOwner', 'property')
            ->orderBy('id')
            ->get();

        if ($links->isEmpty()) {
            return [];
        }

        Feature::for($links->map(fn (UnitOwnerUser $link): Property => $link->property)->all())->load(UnitOwners::class);

        return array_values($links
            ->filter(fn (UnitOwnerUser $link): bool => Feature::for($link->property)->active(UnitOwners::class))
            ->map(fn (UnitOwnerUser $link): OwnerInvitationData => OwnerInvitationData::fromLink($link))
            ->all());
    }

    public function card(UnitOwnerUser $link): OwnerPropertyData
    {
        $scope = UnitOwnerScope::forLink($link);
        $today = $this->today($link->property);
        $units = $this->units($scope, $today);
        $stats = $this->dashboardStats->for($scope, $today, showAmounts: false);

        return OwnerPropertyData::fromProperty(
            $link->property,
            unitCount: count(array_filter($units, fn (OwnerUnitData $unit): bool => $unit->current)),
            nightsBookedThisMonth: $stats->nightsBookedThisMonth,
        );
    }

    /** @return list<OwnerUnitData> */
    public function units(UnitOwnerScope $scope, CarbonImmutable $today): array
    {
        return array_values($scope->contracts()
            ->filter(fn (RoomOwnerContract $contract): bool => $contract->room->property_id === $scope->propertyId()
                && $contract->room->roomType->sell_unit === SellUnit::Room)
            ->map(fn (RoomOwnerContract $contract): OwnerUnitData => OwnerUnitData::fromContract($contract, $today))
            ->sortByDesc('current')
            ->all());
    }

    public function today(Property $property): CarbonImmutable
    {
        return $this->businessDate->date($property) ?? now($property->settings?->time_zone)->startOfDay();
    }

    /** @return Builder<UnitOwnerUser> */
    private function links(User $user): Builder
    {
        return UnitOwnerUser::query()
            ->where('user_id', $user->id)
            ->whereHas('unitOwner', fn ($query) => $query->whereNull('archived_at')
                ->whereColumn('unit_owners.property_id', 'unit_owner_users.property_id'));
    }
}
