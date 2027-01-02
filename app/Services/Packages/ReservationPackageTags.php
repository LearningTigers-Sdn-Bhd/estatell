<?php

namespace App\Services\Packages;

use App\Data\Packages\ReservationPackageTagData;
use App\Enums\EventStatus;
use App\Enums\PackageStayRole;
use App\Enums\PricingBasis;
use App\Enums\ReservationStatus;
use App\Models\Event;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use Illuminate\Support\Collection;

/**
 * The package line of each reservation in the reservations list. The name is the package plan of the selling
 * reservation (a partner stay is booked on its lodge's complimentary plan, so its own plan is not the package). A
 * partner stay says where its room is billed: the selling lodge and its reference. The seller and a paid stay of a trip
 * list the trip's other stays that are not cancelled (the seller left out), in order, third-party hotels and then day trips included. A
 * trip without a package is named "Trip". Six queries for a page. Reads only.
 */
class ReservationPackageTags
{
    /**
     * @param  Collection<int, Reservation>  $reservations
     * @return array<int, ReservationPackageTagData> By reservation id. A reservation that is not part of a package is left out.
     */
    public function forReservations(Collection $reservations): array
    {
        $own = PackageStay::query()->whereIn('reservation_id', $reservations->pluck('id')->all())->get();

        if ($own->isEmpty()) {
            return [];
        }

        $stays = PackageStay::query()
            ->whereIn('package_group_id', $own->pluck('package_group_id')->unique()->all())
            ->with(['property:id,name', 'reservation:id,reference,status'])
            ->orderBy('leg_order')
            ->get()
            ->groupBy('package_group_id');
        $sellerIds = array_values($own->pluck('selling_reservation_id')->map(intval(...))->unique()->all());
        $names = $this->packageNames($sellerIds);
        $hotels = PackageExternalLeg::query()->whereIn('selling_reservation_id', $sellerIds)->get()->groupBy('selling_reservation_id');

        $dayTrips = Event::query()->whereIn('trip_id', $own->pluck('package_group_id')->unique()->all())->where('status', '<>', EventStatus::Cancelled)->with('property:id,name')->orderBy('starts_on')->get()->groupBy('trip_id');
        $tags = [];

        foreach ($own as $link) {
            $group = $stays->get($link->package_group_id, collect());
            $name = $names->get($link->selling_reservation_id) ?? __('Package');

            if ($link->role === PackageStayRole::Partner) {
                $seller = $group->firstWhere('role', PackageStayRole::Seller);
                $tags[$link->reservation_id] = new ReservationPackageTagData($name, $seller === null ? null : __('Room billed at :lodge · :reference', [
                    'lodge' => $seller->property->name,
                    'reference' => $seller->reservation->reference,
                ]));

                continue;
            }

            if ($link->role === PackageStayRole::Stay) {
                $name = $group->contains('role', PackageStayRole::Seller) ? $name : __('Trip');
            }

            $places = $group
                ->filter(fn (PackageStay $stay): bool => $stay->reservation_id !== $link->reservation_id && $stay->role !== PackageStayRole::Seller && $stay->reservation->status !== ReservationStatus::Cancelled)
                ->map(fn (PackageStay $stay): array => [$stay->leg_order, $stay->property->name])
                ->concat($hotels->get($link->selling_reservation_id, collect())->map(fn (PackageExternalLeg $leg): array => [$leg->leg_order, $leg->hotel_name]))
                ->sortBy(0)
                ->pluck(1)
                ->concat($dayTrips->get($link->package_group_id, collect())->map(fn (Event $dayTrip): string => __(':lodge (day trip)', ['lodge' => $dayTrip->property->name])));

            $tags[$link->reservation_id] = new ReservationPackageTagData($name, $places->isEmpty() ? null : __('Also at :places', ['places' => $places->implode(', ')]));
        }

        return $tags;
    }

    /**
     * The package plan name of each selling reservation: the plan of its first unit on a package plan.
     *
     * @param  list<int>  $sellerIds
     * @return Collection<int, string> By selling reservation id.
     */
    public function packageNames(array $sellerIds): Collection
    {
        return ReservationUnit::query()
            ->whereIn('reservation_id', $sellerIds)
            ->whereHas('ratePlan', fn ($plan) => $plan->where('pricing_basis', PricingBasis::Package))
            ->with('ratePlan:id,name')
            ->orderBy('id')
            ->get()
            ->unique('reservation_id')
            ->mapWithKeys(fn (ReservationUnit $unit): array => [$unit->reservation_id => $unit->ratePlan->name]);
    }
}
