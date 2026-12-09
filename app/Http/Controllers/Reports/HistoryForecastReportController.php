<?php

namespace App\Http\Controllers\Reports;

use App\Data\Property\CurrencyData;
use App\Data\Reports\HistoryForecastRow;
use App\Enums\PageOrientation;
use App\Enums\PermissionEnum;
use App\Enums\ReportKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Models\Property;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\RoomStatsChart;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class HistoryForecastReportController extends Controller
{
    /**
     * The History & forecast page: one row for each date from `?from` to `?to`, past and future, unpaged, in two
     * sections: Actual, then Today and forecast. It opens on the business date's month. See docs/22-reports/04-history-and-forecast.md.
     */
    public function __invoke(ReportFiltersRequest $request, Property $property, ReportLayoutResolver $layoutResolver, RoomStatsChart $roomStatsChart): Response
    {
        $key = ReportKey::HistoryForecast;
        $filters = $request->filters();
        $layout = $layoutResolver->resolve($property, $key);
        $allRows = $key->report()->rows($property, $filters);

        $rows = new LengthAwarePaginator($allRows, count($allRows), max(1, count($allRows)), 1, ['path' => $request->url()]);

        return Inertia::render('reports/history-forecast', [
            'rows' => HistoryForecastRow::collect($rows->withQueryString(), PaginatedDataCollection::class),
            'totals' => $key->totals($allRows),
            'chart' => $roomStatsChart->historyForecast($allRows, $filters),
            'sections' => $key->sections($allRows, $filters),
            'sort' => $key->defaultSort(),
            'layout' => $layout,
            'orientationOptions' => PageOrientation::options(),
            'canEditLayout' => $request->user()->can(PermissionEnum::SettingsManage->value),
            'from' => $filters->from,
            'to' => $filters->to,
            'maxRangeDays' => $key->maxRangeDays(),
            'presets' => $key->datePresets(),
            'currency' => CurrencyData::forProperty($property),
        ]);
    }
}
