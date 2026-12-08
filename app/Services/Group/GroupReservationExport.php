<?php

namespace App\Services\Group;

use App\Data\Group\GroupReservationScreen;
use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reports\ReservationRow;
use App\Enums\ColumnAlign;
use App\Enums\ReportKey;
use App\Enums\ReservationGrouping;
use App\Enums\SpreadsheetFormat;
use App\Models\Property;
use App\Models\PropertyGroup;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReservationsReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The rows and columns of a Group › Reservations export: the rows on screen for the dates given, in the list's order
 * and grouping. An export of more than `ROW_LIMIT` rows is refused, never cut short. The columns are the property list's default fields with Property
 * first. When the properties use more than one currency, a Currency column follows Property and the money headings
 * carry no currency. Each property keeps its own dates while the view's dates are relative (the screen's scope moves
 * them). See docs/12-reservations/18-list-views.md#phase-5-group-mode.
 */
class GroupReservationExport
{
    /** The most rows an export holds. */
    public const int ROW_LIMIT = 5000;

    /**
     * @param  int  $rowLimit  The most rows an export holds; `ROW_LIMIT` outside tests.
     */
    public function __construct(
        private ReservationsReport $report,
        private ReportLayoutResolver $layouts,
        private int $rowLimit = self::ROW_LIMIT,
    ) {}

    /**
     * Reads one row more than the limit to tell a full export from a cut one.
     *
     * @return list<ReservationRow>
     *
     * @throws ValidationException When the dates hold more rows than the limit, on `to`.
     */
    public function rows(GroupReservationScreen $screen, string $from, string $to): array
    {
        $byId = $screen->listed->keyBy('id');
        $rows = $this->report->rowsFor($screen->scope, $screen->filters->withStay($from, $to), null, $this->rowLimit + 1);

        if (count($rows) > $this->rowLimit) {
            throw ValidationException::withMessages([
                'to' => __('This export has more than :count rows. Pick fewer dates or a narrower tab.', ['count' => number_format($this->rowLimit)]),
            ]);
        }

        return array_map(
            fn (ReservationRow $row): ReservationRow => $row->inGroup(
                $byId[$row->property_id]->name,
                $this->currencyOf($byId[$row->property_id]),
                $screen->guests[$row->property_id] ?? false,
            ),
            $rows,
        );
    }

    public function layout(GroupReservationScreen $screen): ReportLayoutData
    {
        $layout = $this->layouts->defaults($screen->first, ReportKey::Reservations);

        return new ReportLayoutData($layout->orientation, [
            new ReportLayoutColumnData('property', __('Property'), ColumnAlign::Left, true, ColumnAlign::Left),
            ...($this->currency($screen) === null ? [new ReportLayoutColumnData('currency', __('Currency'), ColumnAlign::Left, true, ColumnAlign::Left)] : []),
            ...$layout->columns,
        ]);
    }

    /**
     * The currency code every listed property uses, or null when they differ.
     */
    public function currency(GroupReservationScreen $screen): ?string
    {
        $codes = $screen->listed->map(fn (Property $property): ?string => $this->currencyOf($property))->unique();

        return $codes->count() === 1 ? $codes->first() : null;
    }

    public function grouped(GroupReservationScreen $screen): bool
    {
        return $screen->filters->groupBy !== ReservationGrouping::None;
    }

    /**
     * The PDF table: the headings and cells of the visible columns, with a heading row before each group when grouped.
     *
     * @param  list<ReservationRow>  $rows
     * @return array{headings: list<string>, rows: list<list<string>>, headingRows: list<int>}
     */
    public function table(GroupReservationScreen $screen, array $rows): array
    {
        $columns = $this->layout($screen)->visibleColumns();
        $currency = $this->currency($screen);
        $table = [];
        $headingRows = [];
        $section = null;

        foreach ($rows as $row) {
            if ($this->grouped($screen) && $row->group_title !== $section) {
                $section = $row->group_title;
                $headingRows[] = count($table);
                $table[] = [(string) $section];
            }

            $cells = $row->cells();
            $table[] = array_map(fn (ReportLayoutColumnData $column): string => $cells[$column->key] ?? '', $columns);
        }

        return [
            'headings' => array_map(fn (ReportLayoutColumnData $column): string => $column->heading($currency), $columns),
            'rows' => $table,
            'headingRows' => $headingRows,
        ];
    }

    /**
     * The PDF subtitle: the tab, the dates, the property picked and the search.
     */
    public function subtitle(GroupReservationScreen $screen, string $from, string $to): string
    {
        $fromLabel = CarbonImmutable::parse($from)->format('j M Y');
        $toLabel = CarbonImmutable::parse($to)->format('j M Y');

        return implode(' · ', array_filter([
            $screen->open->name,
            $fromLabel === $toLabel ? $fromLabel : "{$fromLabel} – {$toLabel}",
            $screen->shiftsDates() ? __("Dates follow each property's business date") : null,
            $screen->picked?->name,
            $screen->filters->search === null ? null : __('Search ":search"', ['search' => $screen->filters->search]),
        ]));
    }

    public function filename(PropertyGroup $group, string $from, string $to, ?SpreadsheetFormat $format = null): string
    {
        $name = Str::slug("{$group->name} reservations {$from}".($from === $to ? '' : " {$to}"));

        return $format === null ? $name : "{$name}.{$format->value}";
    }

    private function currencyOf(Property $property): ?string
    {
        return $property->settings?->currency->getCurrencyCode();
    }
}
