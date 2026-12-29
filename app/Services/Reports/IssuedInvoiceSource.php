<?php

namespace App\Services\Reports;

use App\Data\Reports\InvoiceSummaryRow;
use App\Models\Property;

/**
 * One kind of issued invoice for the Invoice summary report (`InvoiceKind`). Each source loads its invoices in a fixed
 * number of queries, however many there are. A new kind of invoice is a new source, with no change to the report.
 */
interface IssuedInvoiceSource
{
    /**
     * The invoices of the property issued in the period that are still issued now.
     *
     * @return list<InvoiceSummaryRow>
     */
    public function rows(Property $property, InvoicePeriod $period): array;
}
