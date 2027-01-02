<?php

namespace App\Http\Controllers\ExtraBeds;

use App\Actions\ExtraBeds\AssignExtraBed;
use App\Actions\ExtraBeds\RemoveUnitExtraBed;
use App\Actions\ExtraBeds\UnitExtraBedResult;
use App\Actions\ExtraBeds\UpdateUnitExtraBed;
use App\Http\Controllers\Controller;
use App\Http\Requests\ExtraBeds\UnitExtraBedRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\UnitExtraBed;
use App\Services\ExtraBeds\ExtraBedRefusals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The extra beds of one room of a reservation, on its Add-ons tab. */
class UnitExtraBedController extends Controller
{
    public function __construct(private ExtraBedRefusals $refusals) {}

    public function store(UnitExtraBedRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, AssignExtraBed $assignExtraBed): RedirectResponse
    {
        return $this->respond($assignExtraBed($request->user(), $unit, $request->toNewBed()), $property, $reservation, __('Extra bed added.'));
    }

    public function update(UnitExtraBedRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, UnitExtraBed $extraBed, UpdateUnitExtraBed $updateUnitExtraBed): RedirectResponse
    {
        $result = $updateUnitExtraBed($request->user(), $extraBed, $request->startsOn(), $request->endsOn(), $request->unitAmount(), $request->unitGuestId());

        return $this->respond($result, $property, $reservation, __('Extra bed saved.'));
    }

    /**
     * It has no form, so a refusal is an error toast.
     */
    public function destroy(Request $request, Property $property, Reservation $reservation, ReservationUnit $unit, UnitExtraBed $extraBed, RemoveUnitExtraBed $removeUnitExtraBed): RedirectResponse
    {
        $result = $removeUnitExtraBed($request->user(), $extraBed);

        Inertia::flash('toast', $result->isRefused()
            ? ['type' => 'error', 'message' => $this->refusals->message($result)]
            : ['type' => 'success', 'message' => __('Extra bed removed.')]);

        return back(fallback: route('reservations.add-ons', [$property, $reservation]));
    }

    private function respond(UnitExtraBedResult $result, Property $property, Reservation $reservation, string $message): RedirectResponse
    {
        $response = back(fallback: route('reservations.add-ons', [$property, $reservation]));

        if ($result->isRefused()) {
            return $response->withErrors($this->refusals->errors($result));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return $response;
    }
}
