<?php

namespace App\Services\Reports;

use App\Data\Reports\SearchableReportRow;

/**
 * The report search (`?search`, `ReportKey::hasSearch()`): keeps the rows with a search text that contains the search,
 * case ignored, so `%` and `_` match literally. It runs after the rows are built, so it covers every page, the totals,
 * the summary table and the exports. See docs/22-reports/01-core-reports.md.
 */
class ReportSearch
{
    /**
     * @template TRow of SearchableReportRow
     *
     * @param  list<TRow>  $rows
     * @return list<TRow>
     */
    public function filter(array $rows, ?string $search): array
    {
        if ($search === null || $search === '') {
            return $rows;
        }

        $needle = mb_strtolower($search);

        return array_values(array_filter($rows, fn (SearchableReportRow $row): bool => array_any(
            $row->searchTexts(),
            fn (?string $text): bool => $text !== null && str_contains(mb_strtolower($text), $needle),
        )));
    }
}
