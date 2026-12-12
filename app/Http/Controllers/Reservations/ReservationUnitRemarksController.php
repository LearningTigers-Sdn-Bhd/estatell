<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\SaveUnitRemarks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\SaveUnitRemarksRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ReservationUnitRemarksController extends Controller
{
    /**
     * Save the notes and remarks of one unit from the Room notes Dialog.
     */
    public function update(SaveUnitRemarksRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, SaveUnitRemarks $saveRemarks): RedirectResponse
    {
        $saveRemarks($request->user(), $unit, $request->validated('notes'), $request->remarks());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Room notes saved.')]);

        return back(fallback: route('reservations.show', ['property' => $property, 'reservation' => $reservation]));
    }
}
