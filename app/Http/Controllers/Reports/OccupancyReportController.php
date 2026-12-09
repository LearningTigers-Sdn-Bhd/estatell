<?php

namespace App\Http\Controllers\Reports;

use App\Data\Property\CurrencyData;
use App\Data\Reports\OccupancyRoomTypeRow;
use App\Data\Reports\OccupancyRow;
use App\Enums\PageOrientation;
use App\Enums\PermissionEnum;
use App\Enums\ReportKey;
use App\Enums\TabbedReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Models\Property;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReportPage;
use App\Services\Reports\RoomStatsChart;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class OccupancyReportController extends Controller
{
    /**
     * The Occupancy page, with the open tab (`?tab`, Daily when missing or wrong) as its own report over `?from` to `?to`.
     * Daily has one row for each business date, sorted and paged on the server, and the chart. By room type has one row
     * for each room type, unpaged, in sections, over the whole range or for each day or month (`?group`). Only the open
     * tab's rows are sent.
     */
    public function __invoke(ReportFiltersRequest $request, Property $property, ReportPage $reportPage, ReportLayoutResolver $layoutResolver, RoomStatsChart $roomStatsChart): Response
    {
        $page = TabbedReport::Occupancy;
        $requested = $request->query('tab');
        $tab = $page->tab(is_string($requested) ? $requested : null);
        $key = $page->reportKey($tab);
        $filters = $request->filters();
        $layout = $layoutResolver->resolve($property, $key);
        $allRows = $key->report()->rows($property, $filters);

        [$rows, $sort] = $key->hasFixedOrder()
            ? [new LengthAwarePaginator($allRows, count($allRows), max(1, count($allRows)), 1, ['path' => $request->url()]), $key->defaultSort()]
            : $reportPage->paginate(
                rows: $allRows,
                sort: $request->string('sort')->toString(),
                defaultSort: $key->defaultSort(),
                columnKeys: $layout->visibleKeys(),
                page: max(1, $request->integer('page', 1)),
                path: $request->url(),
            );
        $rowClass = $key === ReportKey::OccupancyByRoomType ? OccupancyRoomTypeRow::class : OccupancyRow::class;

        return Inertia::render('reports/occupancy', [
            'tab' => $tab,
            'tabs' => $this->tabs($property, $filters->from, $filters->to),
            'rows' => $rowClass::collect($rows->withQueryString(), PaginatedDataCollection::class),
            'totals' => $key->totals($allRows),
            'chart' => $key === ReportKey::Occupancy ? $roomStatsChart->occupancy($allRows, $filters) : null,
            'sections' => $key->sections($allRows, $filters),
            'note' => $key->note($property, $filters),
            'sort' => $sort,
            'layout' => $layout,
            'orientationOptions' => PageOrientation::options(),
            'canEditLayout' => $request->user()->can(PermissionEnum::SettingsManage->value),
            'from' => $filters->from,
            'to' => $filters->to,
            'maxRangeDays' => $key->maxRangeDays($filters->group),
            'group' => $filters->group,
            'groupOptions' => $key->groupOptions($filters),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }

    /**
     * Each tab with its label and link, which keeps the dates.
     *
     * @return list<array{value: string, label: string, href: string}>
     */
    private function tabs(Property $property, string $from, string $to): array
    {
        return array_map(fn (string $tab): array => [
            'value' => $tab,
            'label' => $tab === 'daily' ? __('Daily') : __('By room type'),
            'href' => route('reports.occupancy', ['property' => $property->code, 'tab' => $tab, 'from' => $from, 'to' => $to], absolute: false),
        ], array_keys(TabbedReport::Occupancy->tabs()));
    }
}
