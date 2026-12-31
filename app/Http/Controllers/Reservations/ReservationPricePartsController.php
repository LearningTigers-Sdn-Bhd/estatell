<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\Packages\PricePartsUpdateResult;
use App\Actions\Packages\UpdatePriceParts;
use App\Data\Packages\PricePartsUpdatePreviewData;
use App\Data\Packages\PricePartsUpdateRowData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\UpdatePricePartsRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Packages\PlannedPartsUpdate;
use App\Services\Packages\PricePartsUpdatePlan;
use App\Services\Reservations\ReservationRefusals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ReservationPricePartsController extends Controller
{
    public function preview(Property $property, Reservation $reservation, PricePartsUpdatePlan $plan): JsonResponse
    {
        $updates = $plan->for($property, $reservation);
        $changing = array_values(array_filter($updates, fn (PlannedPartsUpdate $update): bool => $update->changes()));

        return response()->json(new PricePartsUpdatePreviewData(
            array_map(PricePartsUpdateRowData::fromPlan(...), $updates),
            $changing === [] ? null : (string) PricePartsUpdatePlan::difference($changing)->getAmount(),
        ));
    }

    public function store(UpdatePricePartsRequest $request, Property $property, Reservation $reservation, UpdatePriceParts $updatePriceParts): RedirectResponse
    {
        $result = $updatePriceParts($request->user(), $property, $reservation, $request->string('reason')->toString(), $request->string('difference')->toString());

        if ($result->isRefused()) {
            return back()->withErrors(match ($result->refusal) {
                PricePartsUpdateResult::REFUSAL_REASON => ['reason' => __('Enter a reason.')],
                PricePartsUpdateResult::REFUSAL_CHANGED => [ReservationRefusals::FORM => __('The totals changed. Close this and open it again.')],
                default => [ReservationRefusals::FORM => __('Nothing to update: the parts are already the same.')],
            });
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('Price parts updated on :count item.|Price parts updated on :count items.', $result->updated)]);

        return back();
    }
}
