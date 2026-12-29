<?php

namespace App\Data\Reports;

/**
 * A report row that the report search (`?search`) can match: `ReportSearch` keeps the row when one of its texts
 * contains the search, case ignored.
 */
interface SearchableReportRow
{
    /**
     * The texts the search looks in, such as the receipt, invoice, folio and booking numbers and the guest name.
     *
     * @return list<string|null>
     */
    public function searchTexts(): array;
}
