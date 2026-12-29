<?php

namespace App\Services\Reports;

use App\Data\Reports\InvoiceSummaryRow;
use App\Enums\FolioStatus;
use App\Models\Folio;
use App\Models\Property;

/**
 * The folio invoices: the Closed folios of the property with an invoice number, dated by `closed_at` as the invoice
 * prints. A reopened folio keeps its number but has no `closed_at`, so it is left out until it closes again. A folio of
 * a trip stay closes without a number and is counted by `TripInvoiceSource`. Two queries, however many folios.
 */
class FolioInvoiceSource implements IssuedInvoiceSource
{
    public function __construct(private InvoiceFigures $figures) {}

    /**
     * @return list<InvoiceSummaryRow>
     */
    public function rows(Property $property, InvoicePeriod $period): array
    {
        $folios = Folio::query()
            ->where('property_id', $property->id)
            ->where('status', FolioStatus::Closed)
            ->whereNotNull('invoice_number')
            ->where('closed_at', '>=', $period->start)
            ->where('closed_at', '<', $period->end)
            ->with(['reservation.booker', 'event:id,number', 'payerGuest', 'payerCompany', 'closer:id,name'])
            ->get();

        $amounts = $this->figures->forFolios(array_values($folios->map(fn (Folio $folio): int => $folio->id)->all()));

        return array_values($folios->map(fn (Folio $folio): InvoiceSummaryRow => InvoiceSummaryRow::fromFolio(
            $folio,
            $amounts[$folio->id] ?? InvoiceAmounts::zero(),
            $period,
        ))->all());
    }
}
