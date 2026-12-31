<?php

namespace App\Services\Packages;

use App\Enums\ReservationStatus;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Trip;
use App\Services\Folio\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the one receipt of a whole trip payment needs from the trip: the shares under its receipt number, the dates of a
 * stay and the trip's own line. It writes nothing. See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class TripReceipt
{
    /**
     * Every share of the payment, in the order `PayTrip` recorded them (the stays in date order).
     *
     * @return Collection<int, Payment>
     */
    public function shares(Payment $payment): Collection
    {
        return Payment::query()
            ->where('trip_id', $payment->trip_id)
            ->where('receipt_number', $payment->receipt_number)
            ->orderBy('id')
            ->get();
    }

    /**
     * The dates of the whole trip and how many properties it stays at, such as "10–13 Jan 2027 · 2 properties". Cancelled
     * stays are left out, unless every stay is cancelled. A third-party hotel counts in the dates only.
     */
    public function tripText(Trip $trip): string
    {
        $links = PackageStay::query()->where('package_group_id', $trip->id)->with('reservation.units')->get();
        $live = $links->reject(fn (PackageStay $link): bool => $link->reservation->status === ReservationStatus::Cancelled);
        $shown = $live->isEmpty() ? $links : $live;
        $hotels = PackageExternalLeg::query()->whereIn('selling_reservation_id', $links->pluck('selling_reservation_id')->unique())->get();
        $stays = $shown->map(fn (PackageStay $link): array => $this->dates($link->reservation));
        $arrival = CarbonImmutable::parse($stays->pluck(0)->concat($hotels->pluck('arrival_date'))->min());
        $departure = CarbonImmutable::parse($stays->pluck(1)->concat($hotels->pluck('departure_date'))->max());
        $properties = $shown->pluck('property_id')->unique()->count();

        return DateRange::long($arrival, $departure).' · '.trans_choice(':count property|:count properties', $properties);
    }

    public function stayText(Reservation $reservation): string
    {
        return DateRange::long(...$this->dates($reservation));
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function dates(Reservation $reservation): array
    {
        $live = $reservation->units->filter(fn ($unit): bool => $unit->status->holdsInventory());
        $dated = $live->isEmpty() ? $reservation->units : $live;

        return [CarbonImmutable::parse($dated->min('arrival_date')), CarbonImmutable::parse($dated->max('departure_date'))];
    }
}
