<?php

namespace App\Http\Controllers\Boats;

use App\Actions\Boats\AddExtraSailing;
use App\Actions\Boats\AddSailingBoat;
use App\Actions\Boats\CancelDepartureDate;
use App\Actions\Boats\RemoveSailing;
use App\Actions\Boats\ResetDepartureDate;
use App\Actions\Boats\SailingResult;
use App\Actions\Boats\SaveSailing;
use App\Enums\RunKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Boats\BoatDepartureDateRequest;
use App\Http\Requests\Boats\CancelBoatDepartureRequest;
use App\Http\Requests\Boats\SaveBoatSailingRequest;
use App\Models\Property;
use App\Models\TransportDeparture;
use App\Models\TransportRun;
use App\Services\Boats\SailingRefusals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The group menu of the Boats board: change the boat, crew and time of a sailing, add a boat or an extra trip, remove an added
 * boat or an empty extra trip, cancel a departure for a date and go back to the timetable. A departure or sailing of another property is a 404. A refusal is an error toast. See
 * docs/24-transportation/08-boat-trips-board.md#group-menu.
 */
class BoatSailingController extends Controller
{
    public function save(SaveBoatSailingRequest $request, Property $property, SaveSailing $saveSailing, SailingRefusals $refusals): RedirectResponse
    {
        abort_if($request->validated('boat_departure_id') === null, 404);

        $departure = $this->departure($property, (int) $request->validated('boat_departure_id'));
        $sailing = $request->validated('boat_sailing_id') === null
            ? null
            : TransportRun::query()->where('property_id', $property->id)->where('kind', RunKind::Guests->value)->where('transport_departure_id', $departure->id)->findOrFail((int) $request->validated('boat_sailing_id'));

        return $this->respond($saveSailing($request->user(), $departure, $request->sailingDate(), $request->sailingData(), $sailing), $request->boolean('sets_times') ? __('Time saved.') : __('Boat and crew saved.'), $refusals);
    }

    public function store(SaveBoatSailingRequest $request, Property $property, AddSailingBoat $addSailingBoat, AddExtraSailing $addExtraSailing, SailingRefusals $refusals): RedirectResponse
    {
        if ($request->validated('boat_departure_id') === null) {
            return $this->respond($addExtraSailing($request->user(), $property, $request->sailingDate(), $request->sailingData()), __('Extra trip added.'), $refusals);
        }

        $departure = $this->departure($property, (int) $request->validated('boat_departure_id'));

        return $this->respond($addSailingBoat($request->user(), $departure, $request->sailingDate(), $request->sailingData()), __('Boat added.'), $refusals);
    }

    public function destroy(Request $request, Property $property, TransportRun $sailing, RemoveSailing $removeSailing, SailingRefusals $refusals): RedirectResponse
    {
        abort_unless($sailing->property_id === $property->id && $sailing->kind === RunKind::Guests, 404);

        return $this->respond($removeSailing($request->user(), $sailing), $sailing->transport_departure_id === null ? __('Extra trip deleted.') : __('Boat removed.'), $refusals);
    }

    public function reset(BoatDepartureDateRequest $request, Property $property, TransportDeparture $departure, ResetDepartureDate $resetDate, SailingRefusals $refusals): RedirectResponse
    {
        abort_unless($departure->property_id === $property->id, 404);

        return $this->respond($resetDate($request->user(), $departure, $request->sailingDate()), __('Back to the timetable.'), $refusals);
    }

    public function cancel(CancelBoatDepartureRequest $request, Property $property, TransportDeparture $departure, CancelDepartureDate $cancelDate, SailingRefusals $refusals): RedirectResponse
    {
        abort_unless($departure->property_id === $property->id, 404);

        $cancelled = $request->boolean('cancelled');

        return $this->respond($cancelDate($request->user(), $departure, $request->sailingDate(), $cancelled), $cancelled ? __('Trip cancelled.') : __('Trip restored.'), $refusals);
    }

    private function departure(Property $property, int $id): TransportDeparture
    {
        return TransportDeparture::query()->where('property_id', $property->id)->findOrFail($id);
    }

    private function respond(SailingResult $result, string $success, SailingRefusals $refusals): RedirectResponse
    {
        Inertia::flash('toast', $result->isRefused()
            ? ['type' => 'error', 'message' => $refusals->message($result)]
            : ['type' => 'success', 'message' => $success]);

        return back();
    }
}
