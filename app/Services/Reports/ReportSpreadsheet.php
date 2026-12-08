<?php

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportTotals;
use App\Enums\ReportKey;
use App\Enums\SpreadsheetFormat;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelWriter;

/**
 * Writes the rows of a report to a CSV or XLSX file: a header row of the visible column headings in layout order (a
 * money column carries the currency, `ADR (MYR)`), then one row per report row with its typed `values()` (money and counts are numbers), then the total row when the report has one.
 * A grouped list adds a Group column first, from each row's `group` value.
 */
class ReportSpreadsheet
{
    /**
     * Write the file to a temporary path and return it. The caller deletes it after sending.
     *
     * @param  list<ReportRow>  $rows
     * @param  ReportTotals|null  $totals  Written as the last row when given.
     * @param  string|null  $currency  The property currency code for the money headings.
     * @param  bool  $withGroup  Add the Group column first, for a grouped list.
     */
    public function write(ReportLayoutData $layout, array $rows, SpreadsheetFormat $format, ?ReportTotals $totals = null, ?string $currency = null, bool $withGroup = false): string
    {
        $columns = $layout->visibleColumns();
        $path = sys_get_temp_dir().'/'.Str::uuid().'.'.$format->value;

        $writer = SimpleExcelWriter::create($path)
            ->addHeader([
                ...($withGroup ? [__('Group')] : []),
                ...array_map(fn (ReportLayoutColumnData $column): string => $column->heading($currency), $columns),
            ]);

        foreach ($rows as $row) {
            $values = $row->values();

            $writer->addRow([
                ...($withGroup ? [$values['group'] ?? ''] : []),
                ...array_map(fn (ReportLayoutColumnData $column): int|float|string => $values[$column->key] ?? '', $columns),
            ]);
        }

        if ($totals !== null) {
            $values = $totals->valuesFor($columns);

            $writer->addRow(array_map(fn (ReportLayoutColumnData $column): int|float|string => $values[$column->key], $columns));
        }

        $writer->close();

        return $path;
    }

    public function filename(ReportKey $report, ReportFilters $filters, SpreadsheetFormat $format): string
    {
        return "{$report->value}-{$filters->from}".($filters->to === $filters->from ? '' : "-{$filters->to}").".{$format->value}";
    }
}
