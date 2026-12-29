<?php

namespace App\Http\Controllers\Reports;

use App\Data\Property\CurrencyData;
use App\Data\Reports\InvoiceSummaryRow;
use App\Enums\PageOrientation;
use App\Enums\PermissionEnum;
use App\Enums\ReportKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportFiltersRequest;
use App\Models\Property;
use App\Services\Reports\InvoiceSummaryReport;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReportPage;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

class InvoiceSummaryReportController extends Controller
{
    /**
     * The Invoice summary page: every invoice issued from `?from` to `?to`, sorted and paged on the server.
     */
    public function __invoke(ReportFiltersRequest $request, Property $property, ReportPage $reportPage, ReportLayoutResolver $layoutResolver, InvoiceSummaryReport $report): Response
    {
        $key = ReportKey::InvoiceSummary;
        $filters = $request->filters();
        $layout = $layoutResolver->resolve($property, $key);
        $allRows = $report->rows($property, $filters);

        [$rows, $sort] = $reportPage->paginate(
            rows: $allRows,
            sort: $request->string('sort')->toString(),
            defaultSort: $key->defaultSort(),
            columnKeys: $layout->visibleKeys(),
            page: max(1, $request->integer('page', 1)),
            path: $request->url(),
        );

        return Inertia::render('reports/invoice-summary', [
            'rows' => InvoiceSummaryRow::collect($rows->withQueryString(), PaginatedDataCollection::class),
            'totals' => $report->totals($allRows),
            'sort' => $sort,
            'layout' => $layout,
            'orientationOptions' => PageOrientation::options(),
            'canEditLayout' => $request->user()->can(PermissionEnum::SettingsManage->value),
            'from' => $filters->from,
            'to' => $filters->to,
            'maxRangeDays' => $key->maxRangeDays(),
            'search' => $filters->search ?? '',
            'currency' => CurrencyData::forProperty($property),
        ]);
    }
}
