<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\ReservationResult;
use App\Actions\Reservations\UpdateBookingDetails;
use App\Enums\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\UpdateBookingDetailsRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Folio\MasterPaymentsHeld;
use App\Services\Reservations\ReservationRefusals;
use App\Services\Reservations\RoutingChangeNotice;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ReservationBookingDetailsController extends Controller
{
    /**
     * Save the booking details together. A refusal goes back to the form as an error on its field. A company change that
     * leaves room lines or an advance on a unit's own folio saves with a warning toast.
     */
    public function update(UpdateBookingDetailsRequest $request, Property $property, Reservation $reservation, UpdateBookingDetails $updateBookingDetails, ReservationRefusals $refusals, MasterPaymentsHeld $masterPaymentsHeld, RoutingChangeNotice $notice): RedirectResponse
    {
        $overrideReason = $request->user()->can(PermissionEnum::CompanyCreditOverride->value) ? $request->input('credit_override_reason') : null;
        $result = $updateBookingDetails($request->user(), $reservation, $request->changes(), $overrideReason);
        $fallback = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            $detail = $result->refusal === ReservationResult::REFUSAL_MASTER_HAS_PAYMENTS
                ? $masterPaymentsHeld->label($reservation, (string) $result->detail)
                : $result->detail;

            return back(fallback: $fallback)->withErrors($refusals->errors((string) $result->refusal, detail: $detail));
        }

        Inertia::flash('toast', $notice->toast(__('Booking details saved.'), $reservation, $result->unitsWithPostedRoomLines, $result->unitAdvances));

        return back(fallback: $fallback);
    }
}
