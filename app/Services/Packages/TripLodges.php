<?php

namespace App\Services\Packages;

use App\Data\Packages\TripLodgeOptionData;
use App\Data\Reservations\RatePlanOptionData;
use App\Enums\PermissionEnum;
use App\Enums\PricingBasis;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use App\Models\User;
use App\Services\Platform\Impersonation;
use App\Services\Reservations\ReservationFormOptions;
use App\Services\Staff\StaffProperties;

/**
 * The lodges a trip can book from this lodge: this lodge, and each lodge of its group that is active for the user and
 * where they have `reservations.manage`. Access is never widened through the group, and a View as session covers only
 * its own lodge. Reads only.
 * See docs/09-packages/04-cross-property-packages.md#booking.
 */
class TripLodges
{
    public function __construct(private StaffProperties $staffProperties, private ReservationFormOptions $formOptions, private Impersonation $impersonation) {}

    /**
     * Whether the New menu lists Trip here: the lodge is in a group, or one of its packages has an itinerary.
     */
    public function offersTrips(Property $property): bool
    {
        return $property->property_group_id !== null || RatePlanPackageLeg::query()->where('property_id', $property->id)->exists();
    }

    public function canBookAt(User $actor, Property $property, Property $lodge): bool
    {
        if ($lodge->id === $property->id) {
            return true;
        }

        return $property->property_group_id !== null
            && ! $this->impersonation->isActive()
            && $lodge->property_group_id === $property->property_group_id
            && in_array($lodge->id, $this->staffProperties->activePropertyIds($actor), true)
            && $this->canManageAt($actor, $lodge);
    }

    /**
     * This lodge first, then the other lodges the user can book, by name, each with its room types and the plans a paid
     * stay may use.
     *
     * @return list<TripLodgeOptionData>
     */
    public function options(User $actor, Property $property): array
    {
        $others = $property->property_group_id === null || $this->impersonation->isActive() ? collect() : Property::query()
            ->where('property_group_id', $property->property_group_id)
            ->whereKeyNot($property->id)
            ->whereIn('id', $this->staffProperties->activePropertyIds($actor))
            ->orderBy('name')
            ->get()
            ->filter(fn (Property $lodge): bool => $this->canManageAt($actor, $lodge));

        return array_values(collect([$property])->concat($others)->map(function (Property $lodge) use ($property): TripLodgeOptionData {
            $options = $this->formOptions->addUnit($lodge);
            $paidPlanIds = RatePlan::query()->where('property_id', $lodge->id)->active()->forStays()
                ->where('pricing_basis', '<>', PricingBasis::DayUse)->where('is_complimentary', false)
                ->pluck('id')->all();

            return new TripLodgeOptionData(
                id: $lodge->id,
                code: $lodge->code,
                name: $lodge->name,
                isThis: $lodge->id === $property->id,
                roomTypes: $options->roomTypes,
                ratePlans: array_values(array_filter($options->ratePlans, fn (RatePlanOptionData $plan): bool => in_array($plan->id, $paidPlanIds, true))),
            );
        })->all());
    }

    /**
     * Whether the lodges are one company, so one trip invoice can cover their stays: the lodges with company details set
     * have the same legal name, TIN and SST registration. A lodge with none of them set is not compared.
     *
     * @param  iterable<Property>  $lodges
     */
    public function oneCompany(iterable $lodges): bool
    {
        $companies = [];

        foreach ($lodges as $lodge) {
            $lodge->loadMissing('eInvoiceSetting');
            $parts = [
                mb_strtolower(trim((string) $lodge->legal_name)),
                trim((string) $lodge->eInvoiceSetting?->supplier_tin),
                trim((string) $lodge->eInvoiceSetting?->supplier_sst_registration),
            ];

            if (implode('', $parts) !== '') {
                $companies[implode('|', $parts)] = true;
            }
        }

        return count($companies) <= 1;
    }

    /**
     * Whether the actor may do `$permission` at a lodge of the trip: this lodge by the request's own check, another lodge
     * only outside a View as session, with an active membership there and the permission. The permission team is
     * switched and put back.
     */
    public function allows(User $actor, Property $property, Property $lodge, PermissionEnum $permission): bool
    {
        if ($lodge->id === $property->id) {
            return $actor->can($permission->value);
        }

        return ! $this->impersonation->isActive()
            && in_array($lodge->id, $this->staffProperties->activePropertyIds($actor), true)
            && $this->can($actor, $lodge, $permission);
    }

    private function canManageAt(User $actor, Property $lodge): bool
    {
        return $this->can($actor, $lodge, PermissionEnum::ReservationsManage);
    }

    private function can(User $actor, Property $lodge, PermissionEnum $permission): bool
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($lodge->id);

        try {
            $actor->unsetRelation('roles')->unsetRelation('permissions');

            return $actor->can($permission->value);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
