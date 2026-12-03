<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\ResetReservationConfirmationLetter;
use App\Actions\Reservations\SaveConfirmationLetterAsTemplate;
use App\Actions\Reservations\SaveReservationConfirmationLetter;
use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\SaveConfirmationLetterAsTemplateRequest;
use App\Http\Requests\Reservations\SaveReservationConfirmationLetterRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Reservations\ConfirmationLetterPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * A booking's confirmation letter: the PDF, and staff edits to it from the preview sheet.
 * See docs/12-reservations/17-confirmation-letter.md#preview-sheet.
 */
class ConfirmationLetterController extends Controller
{
    /**
     * The confirmation letter as an A4 PDF shown inline, with the booking's own edits. It is rendered on demand.
     * `?locale=` picks the language. A reservation with no live unit has no letter: 404.
     */
    public function show(Request $request, Property $property, Reservation $reservation, ConfirmationLetterPdf $confirmationLetterPdf): Response
    {
        $letter = $confirmationLetterPdf->forReservation($property, $reservation, Locale::tryFrom((string) $request->query('locale')));

        abort_if($letter === null, 404);

        return response($letter['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$letter['document']->fileName.'"',
        ]);
    }

    public function update(SaveReservationConfirmationLetterRequest $request, Property $property, Reservation $reservation, SaveReservationConfirmationLetter $saveReservationConfirmationLetter): RedirectResponse
    {
        $edit = $saveReservationConfirmationLetter(
            $property,
            $reservation,
            $request->locale(),
            $request->user(),
            $request->validated('body'),
            $request->boolean('show_prices'),
            $request->boolean('show_payment_details'),
        );

        if ($edit === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This booking has no confirmation letter: no unit is live.')]);
        }

        return back();
    }

    public function destroy(Request $request, Property $property, Reservation $reservation, ResetReservationConfirmationLetter $resetReservationConfirmationLetter): RedirectResponse
    {
        $locale = Locale::from($request->validate(['locale' => ['required', Rule::enum(Locale::class)]])['locale']);

        Inertia::flash('toast', $resetReservationConfirmationLetter($reservation, $locale)
            ? ['type' => 'success', 'message' => __('The letter is back to its template.')]
            : ['type' => 'error', 'message' => __('The letter already follows its template.')]);

        return back();
    }

    public function storeTemplate(SaveConfirmationLetterAsTemplateRequest $request, Property $property, Reservation $reservation, SaveConfirmationLetterAsTemplate $saveConfirmationLetterAsTemplate): RedirectResponse
    {
        $document = $saveConfirmationLetterAsTemplate($property, $reservation, $request->locale(), $request->user(), $request->validated('name'));

        Inertia::flash('toast', $document === null
            ? ['type' => 'error', 'message' => __('Edit the letter first, then save it as a new letter.')]
            : ['type' => 'success', 'message' => __('Letter ":name" saved. Link room types to it in Settings.', ['name' => $document->name])]);

        return back();
    }
}
