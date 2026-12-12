<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\FrontDesk\SwapUnitRooms;
use App\Actions\Reservations\AssignmentResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\SwapUnitPreviewRequest;
use App\Http\Requests\Reservations\SwapUnitRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Reservations\ReservationRefusals;
use App\Services\Reservations\UnitSwapPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ReservationUnitSwapController extends Controller
{
    public function preview(SwapUnitPreviewRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, UnitSwapPreview $preview): JsonResponse
    {
        return response()->json($preview->build($unit, $request->other($property)));
    }

    public function store(SwapUnitRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, SwapUnitRooms $swapUnitRooms, ReservationRefusals $refusals): RedirectResponse
    {
        $other = $request->other($property);
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
        $result = $other === null
            ? AssignmentResult::refused(AssignmentResult::REFUSAL_SWAP_UNIT_NOT_FOUND)
            : $swapUnitRooms($request->user(), $unit, $other, $request->string('reason')->toString());

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->swapErrors($result));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rooms swapped.')]);

        return back(fallback: $page);
    }
}
