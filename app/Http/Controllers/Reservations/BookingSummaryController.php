<?php

namespace App\Http\Controllers\Reservations;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Packages\TripSummary;
use App\Services\Property\PrintedPdf;
use App\Services\Reservations\BookingSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class BookingSummaryController extends Controller
{
    /**
     * The booking summary as an A4 PDF shown inline. It is rendered on demand and stores nothing. `?prices=0` prints it
     * without prices; a reservation with no company ignores that. A reservation in a trip prints the whole trip.
     */
    public function __invoke(Request $request, Property $property, Reservation $reservation, BookingSummary $bookingSummary, PrintedPdf $printedPdf): Response
    {
        $summary = $bookingSummary->for($property, $reservation, $request->boolean('prices', true), forPrint: true);

        $trips = app(TripSummary::class);

        return $printedPdf->make($property, 'pdf.booking-summary', [
            'summary' => $summary,
            'trip' => $trips->hasOtherStays($reservation) ? $trips->for($property, $reservation, $request->boolean('prices', true)) : null,
        ])->stream($property->bookingSummarySetting->title->fileName($reservation->reference));
    }
}
