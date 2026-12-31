<?php

namespace App\Services\Packages;

use App\Data\Packages\AddDayTripOptionsData;
use App\Data\Packages\DayTripLodgeData;
use App\Enums\PermissionEnum;
use App\Features\Facilities;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Trip;
use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * Where a trip can add a day trip, and its tours: this lodge and each lodge of its group with the Facilities feature on
 * and a tour, where the user has `events.manage` and `facilities.book`. Reads only.
 * See docs/09-packages/04-cross-property-packages.md#day-trips.
 */
class DayTripOptions
{
    public function __construct(
        private TripLodges $tripLodges,
        private TourOptions $tourOptions,
        private AddTripStayOptions $addTripStayOptions,
    ) {}

    /**
     * Whether the reservation page offers Add day trip: as Add stay to trip, when a lodge of the group has a tour. The
     * user's access at each lodge is checked when the Sheet opens.
     */
    public function isOffered(Property $property, Reservation $reservation): bool
    {
        return $this->addTripStayOptions->isOffered($property, $reservation)
            && RatePlan::query()
                ->whereIn('property_id', Property::query()->where('property_group_id', $property->property_group_id)->select('id'))
                ->dayPackages()
                ->whereNull('archived_at')
                ->whereHas('tourFacility', fn ($facilities) => $facilities->where('active', true))
                ->exists();
    }

    public function canBookAt(User $actor, Property $property, Property $lodge): bool
    {
        return ($lodge->id === $property->id || ($property->property_group_id !== null && $lodge->property_group_id === $property->property_group_id))
            && Feature::for($lodge)->active(Facilities::class)
            && $this->tripLodges->allows($actor, $property, $lodge, PermissionEnum::EventsManage)
            && $this->tripLodges->allows($actor, $property, $lodge, PermissionEnum::FacilitiesBook);
    }

    /**
     * This lodge first, then the others by name. A lodge with no tour is left out. Only the trip lodge's tours count
     * the trip's company, because a company belongs to one lodge.
     *
     * @return list<DayTripLodgeData>
     */
    public function lodges(User $user, Property $property, ?Property $tripLodge = null, ?int $companyId = null): array
    {
        $others = $property->property_group_id === null ? collect() : Property::query()
            ->where('property_group_id', $property->property_group_id)
            ->whereKeyNot($property->id)
            ->orderBy('name')
            ->get();

        return array_values(collect([$property])->concat($others)
            ->filter(fn (Property $lodge): bool => $this->canBookAt($user, $property, $lodge))
            ->map(fn (Property $lodge): DayTripLodgeData => DayTripLodgeData::fromModel($lodge, $this->tourOptions->for($lodge, $lodge->id === $tripLodge?->id ? $companyId : null)))
            ->filter(fn (DayTripLodgeData $lodge): bool => $lodge->tours !== [])
            ->all());
    }

    /**
     * The Sheet of a reservation: its live rooms' guests as the party, and the day after it arrives (its arrival for a
     * one-night stay).
     */
    public function for(User $user, Property $property, Reservation $reservation): AddDayTripOptionsData
    {
        $reservation->loadMissing(['units.childAges', 'packageStay']);
        $rooms = $reservation->units->filter(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory());
        $dated = $rooms->isEmpty() ? $reservation->units : $rooms;
        $trip = $reservation->packageStay === null ? null : Trip::query()->with(['property', 'leadReservation'])->find($reservation->packageStay->package_group_id);
        $arrival = $dated->min('arrival_date');
        $next = $arrival->addDay();

        return new AddDayTripOptionsData(
            lodges: $this->lodges($user, $property, $trip->property ?? $property, ($trip->leadReservation ?? $reservation)->company_id),
            adults: max(1, (int) $rooms->sum('adults')),
            childAges: array_values(array_map(intval(...), $rooms->flatMap(fn (ReservationUnit $unit) => $unit->childAges->pluck('age'))->all())),
            defaultDate: ($next->lessThan($dated->max('departure_date')) ? $next : $arrival)->toDateString(),
        );
    }
}
