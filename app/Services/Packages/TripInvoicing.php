<?php

namespace App\Services\Packages;

use App\Enums\EventStatus;
use App\Enums\FolioStatus;
use App\Enums\ReservationStatus;
use App\Models\Event;
use App\Models\Folio;
use App\Models\PackageStay;
use App\Models\Reservation;
use App\Models\Trip;
use App\Services\Folio\ScheduledFolioRows;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which folios the one trip invoice covers. A reservation in a trip with a live stay at another lodge (or a
 * third-party hotel) is invoiced on the trip, so its folios close without a number of their own. The trip invoice
 * covers every folio of every stay and day trip of the trip that is not Voided, cancelled ones included (their fees).
 * It writes nothing. See docs/09-packages/04-cross-property-packages.md#trip-invoice.
 */
class TripInvoicing
{
    public function __construct(private TripSummary $tripSummary, private ScheduledFolioRows $scheduledRows) {}

    /**
     * The trip the reservation is invoiced on, or null when its own folios are invoiced one by one.
     */
    public function tripOf(Reservation $reservation): ?Trip
    {
        if (! $this->tripSummary->hasOtherStays($reservation)) {
            return null;
        }

        return Trip::query()->find($reservation->packageStay?->package_group_id);
    }

    /**
     * Whether the folio closes without an invoice number because the trip invoice covers it.
     */
    public function closesWithoutNumber(Folio $folio): bool
    {
        return $folio->reservation_id !== null
            ? $this->tripOf($folio->reservation()->firstOrFail()) !== null
            : $this->tripOfDayTrip($folio) !== null;
    }

    /**
     * The trip whose issued invoice covers the folio, or null.
     */
    public function invoicedTripOf(Folio $folio): ?Trip
    {
        $tripId = $folio->reservation_id !== null
            ? PackageStay::query()->where('reservation_id', $folio->reservation_id)->value('package_group_id')
            : Event::query()->whereKey($folio->event_id)->value('trip_id');

        return $tripId === null ? null : Trip::query()->whereKey($tripId)->whereNotNull('invoiced_at')->first();
    }

    /**
     * The trip a day trip's folio is invoiced on, or null: an event of no trip, or of a trip whose stays are invoiced
     * one by one (every other stay and day trip is cancelled), so a fee on it gets an invoice number of its own.
     */
    private function tripOfDayTrip(Folio $folio): ?Trip
    {
        $tripId = $folio->event_id === null ? null : Event::query()->whereKey($folio->event_id)->value('trip_id');

        if ($tripId === null) {
            return null;
        }

        $stays = PackageStay::query()
            ->where('package_group_id', $tripId)
            ->whereHas('reservation', fn ($query) => $query->where('status', '<>', ReservationStatus::Cancelled))
            ->with('reservation')
            ->get();

        foreach ($stays as $stay) {
            $trip = $this->tripOf($stay->reservation);

            if ($trip !== null) {
                return $trip;
            }
        }

        return null;
    }

    /**
     * Every folio the trip invoice covers, by lodge and then number. Every event has a folio from the start, so the
     * folio of a cancelled day trip with nothing on it is left out: nobody has to close it before the invoice.
     *
     * @return Collection<int, Folio>
     */
    public function folios(Trip $trip): Collection
    {
        return Folio::query()
            ->where(fn ($owner) => $owner
                ->whereIn('reservation_id', PackageStay::query()->where('package_group_id', $trip->id)->select('reservation_id'))
                ->orWhereIn('event_id', Event::query()->where('trip_id', $trip->id)->select('id')))
            ->where('status', '<>', FolioStatus::Voided)
            ->where(fn ($folio) => $folio
                ->whereNull('event_id')
                ->orWhereHas('lines')
                ->orWhereHas('event', fn ($event) => $event->where('status', '<>', EventStatus::Cancelled)))
            ->with(['property', 'reservation', 'event'])
            ->orderBy('property_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * The day trips whose tour is not charged yet, as "Lodge · event number". The night audit of the tour's day charges
     * it, or staff with Post now; the trip is not invoiced before that, or the tour would be left off the bill.
     *
     * @param  Collection<int, Folio>  $folios  The trip's folios, from `folios()`.
     * @return list<string>
     */
    public function uncharged(Collection $folios): array
    {
        return array_values($folios
            ->filter(fn (Folio $folio): bool => $folio->event !== null && $this->scheduledRows->forFacilityBookings($folio->property->loadMissing('settings'), [$folio->id]) !== [])
            ->map(fn (Folio $folio): string => $folio->property->name.' · '.$folio->event?->number)
            ->all());
    }
}
