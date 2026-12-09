<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\Transportation\ClearTransportLeg;
use App\Actions\Transportation\SetTransportLeg;
use App\Actions\Transportation\SetTransportLegs;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\TransportLegsRequest;
use App\Http\Requests\Transportation\TransportLegRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Transportation\RoadTransport;
use App\Services\Transportation\TransportLegRefusals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Set or clear a unit's legs from the reservation's Transport tab and the Units tab, and Set transport for several rooms.
 * Replaced the boat trip and transfer controllers in step 11. See docs/24-transportation/06-legs.md#transport-tab.
 */
class ReservationTransportController extends Controller
{
    /**
     * A refusal goes back to the Dialog as an error on the field it belongs to. Nothing is saved.
     */
    public function set(TransportLegRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, TransportMode $mode, TransportDirection $direction, SetTransportLeg $setLeg, TransportLegRefusals $refusals): RedirectResponse
    {
        $leg = $request->toLegData($mode, $direction);
        $result = $setLeg($request->user(), $unit, $leg);

        if ($result->isRefused()) {
            return back(fallback: $this->page($property, $reservation))->withErrors($refusals->errors((string) $result->refusal, $mode, $result->detail));
        }

        Inertia::flash('toast', $this->savedToast($result->postedChargeKept, __(':direction saved.', ['direction' => $this->legLabel($mode, $direction, $leg->part)])));

        return back(fallback: $this->page($property, $reservation));
    }

    /**
     * Set or clear the legs of several units at once, from the Set transport Dialog. One refusal saves nothing and the
     * error names the unit. Only the units and legs the Dialog sent are changed.
     */
    public function setMany(TransportLegsRequest $request, Property $property, Reservation $reservation, SetTransportLegs $setLegs, TransportLegRefusals $refusals): RedirectResponse
    {
        $result = $setLegs($request->user(), $reservation, $request->changes());

        if ($result->isRefused()) {
            return back(fallback: $this->page($property, $reservation))->withErrors($refusals->batchErrors((string) $result->refusal, (string) $result->unitLabel, $result->detail));
        }

        Inertia::flash('toast', $this->savedToast($result->postedChargeKept, __('Transport saved.')));

        return back(fallback: $this->page($property, $reservation));
    }

    /**
     * Clear a leg to "Not set", or one part of a transfer in parts (`?part=2`). A refusal is an error toast and nothing is
     * written.
     */
    public function clear(Request $request, Property $property, Reservation $reservation, ReservationUnit $unit, TransportMode $mode, TransportDirection $direction, ClearTransportLeg $clearLeg, TransportLegRefusals $refusals): RedirectResponse
    {
        $part = $mode === TransportMode::Road ? max(1, min(SetTransportLeg::MAX_PARTS, $request->integer('part', 1))) : 1;
        $result = $clearLeg($request->user(), $unit, $mode, $direction, $part);

        if ($result->isRefused()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $refusals->message((string) $result->refusal, $mode)]);

            return back(fallback: $this->page($property, $reservation));
        }

        Inertia::flash('toast', $this->savedToast($result->postedChargeKept, __(':direction removed.', ['direction' => $this->legLabel($mode, $direction, $part)])));

        return back(fallback: $this->page($property, $reservation));
    }

    /** "Transfer in", "Transfer in, part 2" or "Boat in". */
    private function legLabel(TransportMode $mode, TransportDirection $direction, int $part): string
    {
        return $mode === TransportMode::Road ? RoadTransport::partLabel($direction, $part) : $direction->label($mode);
    }

    private function page(Property $property, Reservation $reservation): string
    {
        return route('reservations.transport', ['property' => $property, 'reservation' => $reservation]);
    }

    /**
     * The success toast. A posted charge row was kept, so the toast is a warning and names the folio correction.
     *
     * @return array{type: string, message: string}
     */
    private function savedToast(bool $postedChargeKept, string $message): array
    {
        if (! $postedChargeKept) {
            return ['type' => 'success', 'message' => $message];
        }

        return ['type' => 'warning', 'message' => $message.' '.__('The old charge is already posted. Reverse it on the folio if needed.')];
    }
}
