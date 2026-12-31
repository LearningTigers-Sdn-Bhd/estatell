<?php

namespace App\Services\Packages;

use App\Data\Packages\AddTripStayOptionsData;
use App\Data\Packages\ReservationPackageStayData;
use App\Enums\ReservationStatus;
use App\Enums\SellUnit;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Trip;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use Illuminate\Support\Collection;

/**
 * Whether the reservation page offers Add stay to trip, and the dialog's options. Reads only.
 * See docs/09-packages/04-cross-property-packages.md#add-stay-to-trip.
 */
class AddTripStayOptions
{
    public function __construct(
        private TripLodges $tripLodges,
        private ReservationPackage $reservationPackage,
        private CurrentBusinessDate $businessDate,
        private PropertyToday $propertyToday,
        private TripInvoicing $tripInvoicing,
    ) {}

    /**
     * Offered for a live reservation of a lodge in a property group, while its trip invoice is not issued.
     */
    public function isOffered(Property $property, Reservation $reservation): bool
    {
        return $property->property_group_id !== null && $reservation->status !== ReservationStatus::Cancelled
            && $this->tripInvoicing->tripOf($reservation)?->invoiced_at === null;
    }

    public function for(User $user, Property $property, Reservation $reservation): AddTripStayOptionsData
    {
        $reservation->loadMissing(['units.childAges', 'units.roomType', 'property', 'packageStay']);
        $rooms = $reservation->units->filter(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory())->sortBy('id')->values();
        $package = $this->reservationPackage->for($user, $reservation);
        $trip = $reservation->packageStay === null ? null : Trip::query()->with(['property', 'leadReservation'])->find($reservation->packageStay->package_group_id);
        $stays = $package === null
            ? ($rooms->isEmpty() ? [] : [['name' => $property->name, 'arrival' => $rooms->min('arrival_date')->toDateString(), 'departure' => $rooms->max('departure_date')->toDateString()]])
            : array_values(array_map(
                fn (ReservationPackageStayData $stay): array => ['name' => $stay->name, 'arrival' => (string) $stay->arrival, 'departure' => (string) $stay->departure],
                array_filter($package->stays, fn (ReservationPackageStayData $stay): bool => ! $stay->isCancelled && $stay->eventId === null && $stay->arrival !== null && $stay->departure !== null),
            ));

        return new AddTripStayOptionsData(
            lodges: $this->tripLodges->optionsForCompany($user, $property, $trip->property ?? $property, ($trip->leadReservation ?? $reservation)->company_id),
            rooms: self::parties($rooms),
            stays: $stays,
            today: ($this->businessDate->date($property) ?? $this->propertyToday->date($property))->toDateString(),
        );
    }

    /**
     * The parties a new stay books for the reservation's live units, in unit order: each room with its own adults and
     * children, and the beds of a room type sold by the bed together as one party (a dorm booking holds a bed per guest,
     * so a family of three is three beds, one of them a child's with no adult).
     *
     * @param  Collection<int, ReservationUnit>  $units
     * @return list<array{adults: int, childAges: list<int>}>
     */
    public static function parties(Collection $units): array
    {
        $parties = [];
        $bedsAt = null;
        $bedAdults = 0;
        $bedChildAges = [];

        foreach ($units as $unit) {
            $childAges = array_values(array_map(intval(...), $unit->childAges->pluck('age')->all()));

            if ($unit->roomType?->sell_unit !== SellUnit::Bed) {
                $parties[] = ['adults' => $unit->adults, 'childAges' => $childAges];

                continue;
            }

            $bedsAt ??= count($parties);
            $parties[$bedsAt] = ['adults' => $bedAdults += $unit->adults, 'childAges' => $bedChildAges = [...$bedChildAges, ...$childAges]];
        }

        return array_values($parties);
    }
}
