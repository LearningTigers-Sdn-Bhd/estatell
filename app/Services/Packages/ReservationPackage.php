<?php

namespace App\Services\Packages;

use App\Data\Packages\ReservationPackageData;
use App\Data\Packages\ReservationPackageStayData;
use App\Data\Shared\BadgeData;
use App\Enums\PackageStayRole;
use App\Enums\ReservationStatus;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Spatie\Activitylog\Models\Activity;

/**
 * The package a reservation belongs to, or null: its role and every stay of the package by date, the linked lodges'
 * reservations and the third-party hotels. A stay at a lodge the user cannot open is listed with no link. A live stay
 * whose dates overlap another live stay is flagged, so staff see when one lodge's stay was moved and the others were not.
 * Four queries.
 * See docs/09-packages/04-cross-property-packages.md#reservation-page.
 */
class ReservationPackage
{
    public function __construct(private StaffProperties $staffProperties) {}

    public function for(User $user, Reservation $reservation): ?ReservationPackageData
    {
        $own = $reservation->packageStay;

        if ($own === null) {
            return null;
        }

        $activeIds = $this->staffProperties->activePropertyIds($user);
        $links = PackageStay::query()
            ->where('package_group_id', $own->package_group_id)
            ->with(['property:id,code,name', 'reservation:id,reference,status'])
            ->withMin('reservationUnits as arrival', 'arrival_date')
            ->withMax('reservationUnits as departure', 'departure_date')
            ->get();
        $seller = $links->firstWhere('role', PackageStayRole::Seller);
        $stays = $links->map(function (PackageStay $link) use ($reservation, $activeIds): ReservationPackageStayData {
            $isThis = $link->reservation_id === $reservation->id;
            $canOpen = ! $isThis && in_array($link->property_id, $activeIds, true);
            $isCancelled = $link->reservation->status === ReservationStatus::Cancelled;

            return new ReservationPackageStayData(
                legOrder: $link->leg_order,
                name: $link->property->name,
                arrival: $this->date($link->getAttribute('arrival')),
                departure: $this->date($link->getAttribute('departure')),
                reference: $link->reservation->reference,
                href: $canOpen ? route('reservations.show', ['property' => $link->property->code, 'reservation' => $link->reservation_id]) : null,
                isThis: $isThis,
                isSeller: $link->role === PackageStayRole::Seller,
                isThirdParty: false,
                confirmationNumber: null,
                isCancelled: $isCancelled,
                reservationId: $link->reservation_id,
                canCancel: $canOpen && $link->role === PackageStayRole::Partner && $link->reservation->status === ReservationStatus::Confirmed,
            );
        });
        $hotels = PackageExternalLeg::query()
            ->where('selling_reservation_id', $own->selling_reservation_id)
            ->get()
            ->map(fn (PackageExternalLeg $leg): ReservationPackageStayData => new ReservationPackageStayData(
                legOrder: $leg->leg_order,
                name: $leg->hotel_name,
                arrival: $leg->arrival_date->toDateString(),
                departure: $leg->departure_date->toDateString(),
                reference: null,
                href: null,
                isThis: false,
                isSeller: false,
                isThirdParty: true,
                confirmationNumber: $leg->confirmation_number,
            ));

        return new ReservationPackageData(
            role: new BadgeData($own->role->value, $own->role->label(), $own->role->tone()),
            isSeller: $own->role === PackageStayRole::Seller,
            sellerReference: $seller?->reservation->reference ?? '',
            sellerPropertyName: $seller?->property->name ?? '',
            stays: $this->flagOverlaps(array_values($stays->concat($hotels)->sortBy([['arrival', 'asc'], ['legOrder', 'asc']])->values()->all())),
        );
    }

    /**
     * Flags each live stay whose nights overlap another live stay's. A stay without dates or a cancelled one is skipped.
     *
     * @param  list<ReservationPackageStayData>  $stays
     * @return list<ReservationPackageStayData>
     */
    private function flagOverlaps(array $stays): array
    {
        $live = array_filter($stays, fn (ReservationPackageStayData $stay): bool => ! $stay->isCancelled
            && $stay->arrival !== null && $stay->departure !== null);

        foreach ($live as $i => $stay) {
            foreach ($live as $j => $other) {
                if ($i !== $j && $stay->arrival < $other->departure && $other->arrival < $stay->departure) {
                    $stay->overlaps = true;
                }
            }
        }

        return $stays;
    }

    /**
     * Whether the package set this reservation's room price when it was booked, so the units tab leaves out that
     * booking-time price override: a partner stay (0.00), or the seller unless staff changed the package price (then
     * `package.booked` holds their reason and the note stays). A paid stay of a trip is priced on its own plan, with no
     * such override. A later price change always shows.
     */
    public function pricedAtBooking(Reservation $reservation): bool
    {
        $own = $reservation->packageStay;

        return $own !== null && $this->pricedBy($own);
    }

    /**
     * Whether the reservation is a partner lodge's stay of a cross-property package: booked at 0.00, so the guest pays
     * the selling lodge for everything. Its new transfer parts start as In package.
     * See docs/24-transportation/11-multi-leg-transfers.md#decisions.
     */
    public function isPartnerStay(Reservation $reservation): bool
    {
        return $reservation->packageStay?->role === PackageStayRole::Partner;
    }

    private function pricedBy(PackageStay $own): bool
    {
        if ($own->role === PackageStayRole::Stay) {
            return false;
        }

        return $own->role === PackageStayRole::Partner || ! Activity::query()
            ->where('subject_type', (new Reservation)->getMorphClass())
            ->where('subject_id', $own->selling_reservation_id)
            ->where('event', 'package.booked')
            ->whereNotNull('properties->override_reason')
            ->exists();
    }

    private function date(mixed $value): ?string
    {
        return $value === null ? null : substr((string) $value, 0, 10);
    }
}
