<?php

namespace App\Services\Packages;

use App\Enums\EventStatus;
use App\Enums\FolioType;
use App\Enums\PermissionEnum;
use App\Enums\ReservationStatus;
use App\Enums\TripPaymentScope;
use App\Enums\UnitStatus;
use App\Models\Event;
use App\Models\Folio;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Trip;
use App\Models\User;

/**
 * Whether Record payment on a folio asks what the money pays for, and the answer it starts on. It reads only. See
 * docs/14-payments/01-payments-and-refunds.md#pay-for.
 */
class TripPaymentOffer
{
    public function __construct(private TripLodges $tripLodges) {}

    /**
     * Null when there is nothing to choose: a Third party folio, a cancelled stay, a trip with no other live stay or
     * day trip at a lodge, or an invoiced trip. Whole trip is the start on the folio that holds the stay's bill, where `PayTrip` would
     * put this stay's share: the Master folio, or the only folio of a stay still to come or in-house. This stay only is
     * the start on a guest's own folio beside others, and for a user who cannot record payments at every lodge.
     *
     * Give the folio, or the unit id of a "not started" entry.
     */
    public function startsOn(User $actor, Property $property, Reservation $reservation, ?Folio $folio, ?int $entryUnitId, bool $isOnlyFolio): ?TripPaymentScope
    {
        $own = $reservation->packageStay;

        if ($own === null || $folio?->type === FolioType::ThirdParty) {
            return null;
        }

        $stays = PackageStay::query()
            ->where('package_group_id', $own->package_group_id)
            ->whereHas('reservation', fn ($query) => $query->where('status', '<>', ReservationStatus::Cancelled))
            ->with('property')
            ->get();

        $dayTrips = Event::query()
            ->where('trip_id', $own->package_group_id)
            ->where('status', '<>', EventStatus::Cancelled)
            ->with('property')
            ->get();
        $parts = [...$stays->all(), ...$dayTrips->all()];

        if (count($parts) < 2 || ! $stays->contains('id', $own->id) || Trip::query()->whereKey($own->package_group_id)->whereNull('invoiced_at')->doesntExist()) {
            return null;
        }

        $holdsBill = $folio?->type === FolioType::Master || ($isOnlyFolio && ReservationUnit::query()
            ->where('reservation_id', $reservation->id)
            ->whereKey($folio->reservation_unit_id ?? $entryUnitId)
            ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn])
            ->exists());

        return $holdsBill && array_all($parts, fn (PackageStay|Event $part): bool => $this->tripLodges->allows($actor, $property, $part->property, PermissionEnum::PaymentRecord))
            ? TripPaymentScope::WholeTrip
            : TripPaymentScope::ThisStay;
    }
}
