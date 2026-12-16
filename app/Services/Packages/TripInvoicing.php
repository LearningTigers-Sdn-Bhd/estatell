<?php

namespace App\Services\Packages;

use App\Enums\FolioStatus;
use App\Models\Folio;
use App\Models\PackageStay;
use App\Models\Reservation;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which folios the one trip invoice covers. A reservation in a trip with a live stay at another lodge (or a
 * third-party hotel) is invoiced on the trip, so its folios close without a number of their own. The trip invoice
 * covers every folio of every stay of the trip that is not Voided, cancelled stays included (their fees). It writes
 * nothing. See docs/09-packages/04-cross-property-packages.md#trip-invoice.
 */
class TripInvoicing
{
    public function __construct(private TripSummary $tripSummary) {}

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
        return $folio->reservation_id !== null && $this->tripOf($folio->reservation()->firstOrFail()) !== null;
    }

    /**
     * The trip whose issued invoice covers the folio, or null.
     */
    public function invoicedTripOf(Folio $folio): ?Trip
    {
        if ($folio->reservation_id === null) {
            return null;
        }

        $link = PackageStay::query()->where('reservation_id', $folio->reservation_id)->first();

        return $link === null ? null : Trip::query()->whereKey($link->package_group_id)->whereNotNull('invoiced_at')->first();
    }

    /**
     * Every folio the trip invoice covers, by lodge and then number.
     *
     * @return Collection<int, Folio>
     */
    public function folios(Trip $trip): Collection
    {
        return Folio::query()
            ->whereIn('reservation_id', PackageStay::query()->where('package_group_id', $trip->id)->select('reservation_id'))
            ->where('status', '<>', FolioStatus::Voided)
            ->with(['property', 'reservation'])
            ->orderBy('property_id')
            ->orderBy('id')
            ->get();
    }
}
