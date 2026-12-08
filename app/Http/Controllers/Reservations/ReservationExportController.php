<?php

namespace App\Http\Controllers\Reservations;

use App\Enums\ReportKey;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\ExportReservationsRequest;
use App\Models\Property;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReportPdf;
use App\Services\Reports\ReportSpreadsheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The PDF and the spreadsheet of the reservations list. Front desk staff do not have `reports.view`, so these routes
 * call the same services as `ReportExportController` behind `reservations.view`. The browser sends the dates, the
 * list's filters and sort and the selected ids, never row data: the server runs the list query again with the saved
 * fields. The rows keep the list's sort.
 */
class ReservationExportController extends Controller
{
    public function pdf(ExportReservationsRequest $request, Property $property, ReportLayoutResolver $layoutResolver, ReportPdf $reportPdf): Response
    {
        $report = ReportKey::Reservations;
        $filters = $request->filters();
        $rowKeys = $request->rowKeys();
        $rows = $report->report()->rows($property, $filters, $rowKeys);

        return $reportPdf->make($property, $report, $filters, $layoutResolver->resolve($property, $report), $rowKeys, $rows)
            ->stream($reportPdf->filename($report, $filters));
    }

    public function spreadsheet(ExportReservationsRequest $request, Property $property, ReportLayoutResolver $layoutResolver, ReportSpreadsheet $reportSpreadsheet): BinaryFileResponse
    {
        $report = ReportKey::Reservations;
        $filters = $request->filters();
        $format = $request->spreadsheetFormat();
        $rows = $report->report()->rows($property, $filters, $request->rowKeys());

        return response()
            ->download($reportSpreadsheet->write($layoutResolver->resolve($property, $report), $rows, $format, null, $property->loadMissing('settings')->settings?->currency->getCurrencyCode()), $reportSpreadsheet->filename($report, $filters, $format))
            ->deleteFileAfterSend();
    }
}
