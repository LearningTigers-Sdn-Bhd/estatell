<?php

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportSection;
use App\Data\Reports\ReportTotals;
use App\Enums\ReportKey;
use App\Enums\SpreadsheetFormat;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelWriter;

/**
 * Writes the rows of a report to a CSV or XLSX file: a header row of the visible column headings in layout order (a
 * money column carries the currency, `ADR (MYR)`), then one row per report row with its typed `values()` (money and counts are numbers), then the total row when the report has one.
 * A report that joins its sections (`ReportKey::joinsSections()`) has the total row of each section under its rows and an
 * empty row between sections.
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
     * @param  list<ReportSection>  $sections  The sections to write apart, for a report that joins them. Their rows are in the order of `$rows`.
     */
    public function write(ReportLayoutData $layout, array $rows, SpreadsheetFormat $format, ?ReportTotals $totals = null, ?string $currency = null, bool $withGroup = false, array $sections = []): string
    {
        $columns = $layout->visibleColumns();
        $path = sys_get_temp_dir().'/'.Str::uuid().'.'.$format->value;

        $writer = SimpleExcelWriter::create($path)
            ->addHeader([
                ...($withGroup ? [__('Group')] : []),
                ...array_map(fn (ReportLayoutColumnData $column): string => $column->heading($currency), $columns),
            ]);

        $sectionEnds = [];

        foreach ($sections as $index => $section) {
            $sectionEnds[(string) end($section->rowKeys)] = ['section' => $section, 'isLast' => $index === count($sections) - 1];
        }

        foreach ($rows as $row) {
            $values = $row->values();

            $writer->addRow([
                ...($withGroup ? [$values['group'] ?? ''] : []),
                ...array_map(fn (ReportLayoutColumnData $column): int|float|string => $values[$column->key] ?? '', $columns),
            ]);

            $end = $sectionEnds[(string) $row->key] ?? null;

            if ($end !== null && $end['section']->totals !== null) {
                $writer->addRow($this->totalRow($end['section']->totals, $columns));
            }

            if ($end !== null && ! $end['isLast']) {
                $writer->addRow(array_fill(0, count($columns), ''));
            }
        }

        if ($totals !== null) {
            $writer->addRow($this->totalRow($totals, $columns));
        }

        $writer->close();

        return $path;
    }

    /**
     * @param  list<ReportLayoutColumnData>  $columns
     * @return list<int|float|string>
     */
    private function totalRow(ReportTotals $totals, array $columns): array
    {
        $values = $totals->valuesFor($columns);

        return array_map(fn (ReportLayoutColumnData $column): int|float|string => $values[$column->key], $columns);
    }

    public function filename(ReportKey $report, ReportFilters $filters, SpreadsheetFormat $format): string
    {
        return "{$report->value}-{$filters->from}".($filters->to === $filters->from ? '' : "-{$filters->to}").".{$format->value}";
    }
}
