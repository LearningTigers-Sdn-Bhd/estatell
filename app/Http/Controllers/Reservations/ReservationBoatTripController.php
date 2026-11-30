<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\Boats\ClearBoatTrip;
use App\Actions\Boats\SetBoatTrip;
use App\Actions\Boats\SetBoatTrips;
use App\Enums\TransportDirection;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\BoatTripRequest;
use App\Http\Requests\Reservations\BoatTripsRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Reservations\ReservationRefusals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Set or clear one direction of a unit's boat trip from the Units tab. See docs/24-transportation/02-boat-trips.md#setting-a-trip.
 */
class ReservationBoatTripController extends Controller
{
    /**
     * A refusal goes back to the Dialog as an error on the field it belongs to. Nothing is saved.
     */
    public function set(BoatTripRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, TransportDirection $direction, SetBoatTrip $setBoatTrip, ReservationRefusals $refusals): RedirectResponse
    {
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation, 'unit' => $unit->id]);
        $result = $setBoatTrip($request->user(), $unit, $request->toTripData($direction));

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->boatTripErrors((string) $result->refusal, $result->detail));
        }

        Inertia::flash('toast', $this->savedToast($result->postedFareKept, __('Boat trip saved.')));

        return back(fallback: $page);
    }

    /**
     * Set or clear the trips of several units at once, from the Set boats Dialog. One refusal saves nothing and the error
     * names the unit. Only the units the Dialog sent are changed.
     */
    public function setMany(BoatTripsRequest $request, Property $property, Reservation $reservation, SetBoatTrips $setBoatTrips, ReservationRefusals $refusals): RedirectResponse
    {
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
        $result = $setBoatTrips($request->user(), $reservation, $request->changes());

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->boatTripsErrors((string) $result->refusal, (string) $result->unitLabel, $result->detail));
        }

        Inertia::flash('toast', $this->savedToast($result->postedFareKept, __('Boat trips saved.')));

        return back(fallback: $page);
    }

    /**
     * Clear a direction to "Not set". A refusal is an error toast and nothing is written.
     */
    public function clear(Request $request, Property $property, Reservation $reservation, ReservationUnit $unit, TransportDirection $direction, ClearBoatTrip $clearBoatTrip, ReservationRefusals $refusals): RedirectResponse
    {
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation, 'unit' => $unit->id]);
        $result = $clearBoatTrip($request->user(), $unit, $direction);

        if ($result->isRefused()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => (string) current($refusals->boatTripErrors((string) $result->refusal))]);

            return back(fallback: $page);
        }

        Inertia::flash('toast', $this->savedToast($result->postedFareKept, __('Boat trip cleared.')));

        return back(fallback: $page);
    }

    /**
     * The success toast. A posted fare row was kept, so the toast is a warning and names the folio correction.
     *
     * @return array{type: string, message: string}
     */
    private function savedToast(bool $postedFareKept, string $message): array
    {
        if (! $postedFareKept) {
            return ['type' => 'success', 'message' => $message];
        }

        return ['type' => 'warning', 'message' => $message.' '.__('The old fare is already posted. Reverse it on the folio if needed.')];
    }
}
