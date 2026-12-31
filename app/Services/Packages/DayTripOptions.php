<?php

namespace App\Services\Packages;

use App\Data\Facilities\TourOptionData;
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
        private TripCompanyRates $tripCompanyRates,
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
     * This lodge first, then the others by name, with the tours open to the trip's company, or to a guest with none. A
     * lodge with no tour is left out.
     *
     * @return list<DayTripLodgeData>
     */
    public function lodges(User $user, Property $property, Property $tripLodge, ?int $companyId): array
    {
        return $this->withTours($user, $property, fn (Property $lodge): array => $this->tourOptions->for($lodge, $this->tripCompanyRates->companyIdAt($tripLodge, $lodge, $companyId)));
    }

    /**
     * The same lodges for a trip of this lodge that has no company yet: each agent tour lists the companies of this lodge
     * that may book it, for the page to check with the company picked. A tour open to none of them is left out.
     *
     * @return list<DayTripLodgeData>
     */
    public function lodgesForNewTrip(User $user, Property $property): array
    {
        return $this->withTours($user, $property, function (Property $lodge) use ($property): array {
            $companiesAt = $this->tripCompanyRates->companiesAt($property, $lodge);

            return array_values($this->tourOptions->plans($lodge)
                ->map(fn (RatePlan $plan): TourOptionData => TourOptionData::fromModel($plan, $this->tripCompanyRates->openTo($plan, $companiesAt)))
                ->filter(fn (TourOptionData $tour): bool => $tour->companyIds !== [])
                ->all());
        });
    }

    /**
     * @param  callable(Property): list<TourOptionData>  $tours
     * @return list<DayTripLodgeData>
     */
    private function withTours(User $user, Property $property, callable $tours): array
    {
        $others = $property->property_group_id === null ? collect() : Property::query()
            ->where('property_group_id', $property->property_group_id)
            ->whereKeyNot($property->id)
            ->orderBy('name')
            ->get();

        return array_values(collect([$property])->concat($others)
            ->filter(fn (Property $lodge): bool => $this->canBookAt($user, $property, $lodge))
            ->map(fn (Property $lodge): DayTripLodgeData => DayTripLodgeData::fromModel($lodge, $tours($lodge)))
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
