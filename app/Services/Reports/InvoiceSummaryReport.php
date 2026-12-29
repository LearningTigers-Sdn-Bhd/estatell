<?php

namespace App\Services\Reports;

use App\Data\Reports\InvoiceSummaryRow;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportTotals;
use App\Models\Property;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Every invoice the property issued in the range and that is still issued: folio invoices and trip invoices, one row
 * each, by issue date then number. Each `IssuedInvoiceSource` loads its own kind in a fixed number of queries. The
 * amounts are the invoice as it prints now. See docs/22-reports/01-core-reports.md#built-invoice-summary.
 */
class InvoiceSummaryReport implements HasTotals, Report
{
    /**
     * @var list<IssuedInvoiceSource>
     */
    private array $sources;

    public function __construct(FolioInvoiceSource $folios, TripInvoiceSource $trips, private ReportSearch $search)
    {
        $this->sources = [$folios, $trips];
    }

    /**
     * @param  list<int|string>|null  $rowKeys  `folio:{id}` or `trip:{id}`.
     * @return list<InvoiceSummaryRow>
     */
    public function rows(Property $property, ReportFilters $filters, ?array $rowKeys = null): array
    {
        $period = InvoicePeriod::for($property, $filters);
        $rows = array_merge(...array_map(fn (IssuedInvoiceSource $source): array => $source->rows($property, $period), $this->sources));

        if ($rowKeys !== null) {
            $keys = array_map('strval', $rowKeys);
            $rows = array_filter($rows, fn (InvoiceSummaryRow $row): bool => in_array($row->key, $keys, true));
        }

        usort($rows, fn (InvoiceSummaryRow $a, InvoiceSummaryRow $b): int => [$a->date, $a->invoice] <=> [$b->date, $b->invoice]);

        return $this->search->filter($rows, $filters->search);
    }

    /**
     * The sum of each money column.
     *
     * @param  list<InvoiceSummaryRow>  $rows
     */
    public function totals(array $rows): ReportTotals
    {
        $sums = array_fill_keys(['charges', 'tax', 'total', 'paid', 'city_ledger', 'balance'], BigDecimal::zero());

        foreach ($rows as $row) {
            foreach ($row->money() as $key => $amount) {
                $sums[$key] = $sums[$key]->plus($amount);
            }
        }

        return new ReportTotals([
            'invoice' => null,
            'date' => null,
            'kind' => null,
            'folio' => null,
            'reservation' => null,
            'bill_to' => null,
            'staff' => null,
            ...array_map(fn (BigDecimal $sum): string => (string) $sum->toScale(2, RoundingMode::HalfUp), $sums),
        ]);
    }
}
