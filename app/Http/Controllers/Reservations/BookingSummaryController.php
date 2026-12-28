<?php

namespace App\Http\Controllers\Reservations;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Packages\TripSummary;
use App\Services\Property\PrintedPdf;
use App\Services\Reservations\BookingSummary;
use App\Services\Reservations\BookingSummarySpreadsheet;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The booking summary of a reservation, rendered on demand. It stores nothing. See docs/12-reservations/08-booking-summary.md.
 */
class BookingSummaryController extends Controller
{
    /**
     * The booking summary as an A4 PDF shown inline. `?prices=0` prints it without prices; a reservation with no
     * company ignores that. A reservation in a trip prints the whole trip.
     */
    public function pdf(Request $request, Property $property, Reservation $reservation, BookingSummary $bookingSummary, PrintedPdf $printedPdf): Response
    {
        $summary = $bookingSummary->for($property, $reservation, $request->boolean('prices', true), forPrint: true);

        $trips = app(TripSummary::class);
        $trip = $trips->hasOtherStays($reservation) ? $trips->for($property, $reservation, $request->boolean('prices', true), forPrint: true) : null;

        return $printedPdf->make($property, 'pdf.booking-summary', [
            'summary' => $trip === null ? $summary : $summary->withStay($trip->stay),
            'trip' => $trip,
        ])->stream($property->bookingSummarySetting->title->fileName($reservation->reference));
    }

    /**
     * The booking summary as an Excel download, always with prices. It holds this reservation only, also when the
     * reservation is in a trip.
     */
    public function excel(Property $property, Reservation $reservation, BookingSummary $bookingSummary, BookingSummarySpreadsheet $spreadsheet): BinaryFileResponse
    {
        $summary = $bookingSummary->for($property, $reservation, forPrint: true);

        return response()
            ->download($spreadsheet->write($property, $summary), $property->bookingSummarySetting->title->fileName($reservation->reference, 'xlsx'))
            ->deleteFileAfterSend();
    }
}
