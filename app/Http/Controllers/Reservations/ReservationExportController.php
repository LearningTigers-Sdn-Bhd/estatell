<?php

namespace App\Http\Controllers\Reservations;

use App\Enums\ReportKey;
use App\Enums\ReservationGrouping;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\ExportReservationsRequest;
use App\Http\Requests\Reservations\PreviewReservationFieldsRequest;
use App\Models\Property;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReportPdf;
use App\Services\Reports\ReportSpreadsheet;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationViewFields;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * The PDF and the spreadsheet of the reservations list. Front desk staff do not have `reports.view`, so these routes
 * call the same services as `ReportExportController` behind `reservations.view`. The browser sends the dates, the
 * list's filters and sort and the selected ids, never row data: the server runs the list query again with the fields
 * of the open view. The rows keep the list's grouping and sort: grouped, the PDF has a heading per group and the
 * spreadsheet a Group column first.
 */
class ReservationExportController extends Controller
{
    public function pdf(ExportReservationsRequest $request, Property $property, ReservationDirectory $directory, ReservationViewFields $viewFields, ReportPdf $reportPdf): Response
    {
        $report = ReportKey::Reservations;
        $filters = $request->filters();
        $rowKeys = $request->rowKeys();
        $rows = $report->report()->rows($property, $filters, $rowKeys);

        return $reportPdf->make($property, $report, $filters, $viewFields->layout($property, $directory->openView($property, $request)), $rowKeys, $rows)
            ->stream($reportPdf->filename($report, $filters));
    }

    public function spreadsheet(ExportReservationsRequest $request, Property $property, ReservationDirectory $directory, ReservationViewFields $viewFields, ReportSpreadsheet $reportSpreadsheet): BinaryFileResponse
    {
        $report = ReportKey::Reservations;
        $filters = $request->filters();
        $format = $request->spreadsheetFormat();
        $rows = $report->report()->rows($property, $filters, $request->rowKeys());

        return response()
            ->download($reportSpreadsheet->write(
                $viewFields->layout($property, $directory->openView($property, $request)),
                $rows,
                $format,
                null,
                $property->loadMissing('settings')->settings?->currency->getCurrencyCode(),
                withGroup: ($filters->reservationList->groupBy ?? ReservationGrouping::None) !== ReservationGrouping::None,
            ), $reportSpreadsheet->filename($report, $filters, $format))
            ->deleteFileAfterSend();
    }

    /**
     * The PDF of the list on screen with the unsaved fields of the Fields sheet, shown inline.
     */
    public function preview(PreviewReservationFieldsRequest $request, Property $property, ReportLayoutResolver $layoutResolver, ReportPdf $reportPdf): Response
    {
        $report = ReportKey::Reservations;
        $filters = $request->filters();
        $layout = $layoutResolver->fromDraft($property, $report, $request->orientation(), $request->layoutColumns());

        return $reportPdf->make($property, $report, $filters, $layout, null, $report->report()->rows($property, $filters))
            ->stream($reportPdf->filename($report, $filters));
    }
}
