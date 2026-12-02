<?php

namespace App\Http\Controllers\Reservations;

use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Reservations\ConfirmationLetterPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ConfirmationLetterController extends Controller
{
    /**
     * The confirmation letter as an A4 PDF shown inline. It is rendered on demand and stores nothing. `?locale=` picks
     * the language. A reservation with no live unit has no letter: 404.
     */
    public function __invoke(Request $request, Property $property, Reservation $reservation, ConfirmationLetterPdf $confirmationLetterPdf): Response
    {
        $letter = $confirmationLetterPdf->forReservation($property, $reservation, Locale::tryFrom((string) $request->query('locale')));

        abort_if($letter === null, 404);

        return response($letter['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$letter['document']->fileName.'"',
        ]);
    }
}
