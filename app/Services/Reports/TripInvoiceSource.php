<?php

namespace App\Services\Reports;

use App\Data\Reports\InvoiceSummaryRow;
use App\Enums\FolioStatus;
use App\Models\Event;
use App\Models\Folio;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Collection;

/**
 * The trip invoices issued by the property as the trip lodge, dated by `invoiced_at`. A reopened trip invoice has no
 * `invoiced_at` and is left out. One trip invoice covers the folios of every stay and day trip of the trip, at any lodge, that are
 * not Voided (as `TripInvoicing::folios`), so its amounts are their sum. Five queries, however many trips.
 */
class TripInvoiceSource implements IssuedInvoiceSource
{
    public function __construct(private InvoiceFigures $figures) {}

    /**
     * @return list<InvoiceSummaryRow>
     */
    public function rows(Property $property, InvoicePeriod $period): array
    {
        $trips = Trip::query()
            ->where('property_id', $property->id)
            ->whereNotNull('invoice_number')
            ->where('invoiced_at', '>=', $period->start)
            ->where('invoiced_at', '<', $period->end)
            ->with(['leadReservation.booker', 'invoicer:id,name'])
            ->get();

        if ($trips->isEmpty()) {
            return [];
        }

        $tripOfReservation = PackageStay::query()
            ->whereIn('package_group_id', $trips->modelKeys())
            ->pluck('package_group_id', 'reservation_id');
        $tripOfEvent = Event::query()->whereIn('trip_id', $trips->modelKeys())->pluck('trip_id', 'id');
        $folios = Folio::query()
            ->where(fn ($owner) => $owner->whereIn('reservation_id', $tripOfReservation->keys())->orWhereIn('event_id', $tripOfEvent->keys()))
            ->where('status', '<>', FolioStatus::Voided)
            ->with(['reservation.booker', 'payerGuest', 'payerCompany'])
            ->orderBy('id')
            ->get();
        $amounts = $this->figures->forFolios(array_values($folios->map(fn (Folio $folio): int => $folio->id)->all()));
        $foliosByTrip = $folios->groupBy(fn (Folio $folio): string => $folio->event_id === null ? $tripOfReservation[$folio->reservation_id] : $tripOfEvent[$folio->event_id]);

        return array_values($trips->map(function (Trip $trip) use ($foliosByTrip, $amounts, $period): InvoiceSummaryRow {
            /** @var Collection<int, Folio> $tripFolios */
            $tripFolios = $foliosByTrip->get($trip->id) ?? new Collection;

            return InvoiceSummaryRow::fromTrip($trip, $tripFolios, $this->sum($tripFolios, $amounts), $period);
        })->all());
    }

    /**
     * @param  Collection<int, Folio>  $folios
     * @param  array<int, InvoiceAmounts>  $amounts
     */
    private function sum(Collection $folios, array $amounts): InvoiceAmounts
    {
        return $folios->reduce(
            fn (InvoiceAmounts $sum, Folio $folio): InvoiceAmounts => $sum->plus($amounts[$folio->id] ?? InvoiceAmounts::zero()),
            InvoiceAmounts::zero(),
        );
    }
}
