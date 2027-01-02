<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\FrontDesk\CancelUnitAndRefund;
use App\Actions\FrontDesk\CancelUnitsAndRefund;
use App\Actions\FrontDesk\CancelUnitsResult;
use App\Actions\FrontDesk\ChangeGroupDates;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Actions\FrontDesk\CheckInAllUnits;
use App\Actions\FrontDesk\CheckInAndCollect;
use App\Actions\FrontDesk\CheckInAndCollectResult;
use App\Actions\FrontDesk\CheckInEndedStay;
use App\Actions\FrontDesk\CheckOutAndRefund;
use App\Actions\FrontDesk\CheckOutAsDayUse;
use App\Actions\FrontDesk\CheckOutOverdueStay;
use App\Actions\FrontDesk\EarlyCheckOut;
use App\Actions\FrontDesk\ExtendDepartureTime;
use App\Actions\FrontDesk\MarkNoShow;
use App\Actions\FrontDesk\MoveUnit;
use App\Actions\FrontDesk\MoveUnitStay;
use App\Actions\FrontDesk\ReinstateUnit;
use App\Actions\FrontDesk\UndoCheckIn;
use App\Actions\FrontDesk\UndoCheckOut;
use App\Actions\FrontDesk\UnitStayResult;
use App\Actions\Pos\IssueRoomQrSession;
use App\Actions\Reservations\AssignmentResult;
use App\Data\Reservations\UnitMoveStayPreviewData;
use App\Enums\PermissionEnum;
use App\Enums\SystemTransactionCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\CancelReservationRequest;
use App\Http\Requests\Reservations\CancelUnitRequest;
use App\Http\Requests\Reservations\ChangeGroupDatesRequest;
use App\Http\Requests\Reservations\ChangeUnitDatesRequest;
use App\Http\Requests\Reservations\CheckInAllRequest;
use App\Http\Requests\Reservations\CheckInUnitRequest;
use App\Http\Requests\Reservations\CheckOutAsDayUseRequest;
use App\Http\Requests\Reservations\CheckOutUnitRequest;
use App\Http\Requests\Reservations\LateCheckOutRequest;
use App\Http\Requests\Reservations\MoveUnitPreviewRequest;
use App\Http\Requests\Reservations\MoveUnitRequest;
use App\Http\Requests\Reservations\MoveUnitStayPreviewRequest;
use App\Http\Requests\Reservations\MoveUnitStayRequest;
use App\Http\Requests\Reservations\ReinstateUnitRequest;
use App\Http\Requests\Reservations\UnitPolicyFeeRequest;
use App\Http\Requests\Reservations\UnitUndoRequest;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\FrontDesk\CheckOutAsDayUseQuote;
use App\Services\Payments\PaymentRefusals;
use App\Services\Reservations\GroupDatesPreview;
use App\Services\Reservations\ReservationRefusals;
use App\Services\Reservations\UnitActionPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The unit ⋯ menu actions of the reservation page. A preview route reads what a form shows when it opens and
 * changes nothing. An action route sends choices to one Action, which works out every amount again.
 */
class ReservationUnitStayController extends Controller
{
    public function cancelPreview(Request $request, Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->fee($unit, SystemTransactionCode::CancellationRevenue, (bool) $request->user()?->can(PermissionEnum::PaymentRefund->value)));
    }

    public function cancelAllPreview(Request $request, Property $property, Reservation $reservation, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->cancelAll($reservation, (bool) $request->user()?->can(PermissionEnum::PaymentRefund->value)));
    }

    public function undoCheckInPreview(Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->undoCheckIn($unit));
    }

    public function undoCheckOutPreview(Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->undoCheckOut($unit));
    }

    public function noShowPreview(Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->fee($unit, SystemTransactionCode::NoShowRevenue));
    }

    public function reinstatePreview(Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->reinstate($unit));
    }

    public function checkInPreview(Request $request, Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->checkIn($unit, $request->user()));
    }

    public function checkInAllPreview(Request $request, Property $property, Reservation $reservation, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->checkInAll($reservation, $request->user()));
    }

    public function checkOutPreview(Request $request, Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        $damage = $request->string('damage_amount')->toString();

        return response()->json($preview->checkOut($unit, $request->user(), $request->boolean('left_yesterday'), $request->boolean('stayed_last_night'), preg_match('/^\d+(\.\d{1,2})?$/', $damage) === 1 ? $damage : null));
    }

    public function lateCheckOutPreview(Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->lateCheckOut($unit));
    }

    public function datesPreview(ChangeUnitDatesRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->dates($unit, $request->arrival(), $request->departure(), allowArrivedEarlier: true, canChooseActivities: $request->user()->can(PermissionEnum::FacilitiesBook->value)));
    }

    public function movePreview(MoveUnitPreviewRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview): JsonResponse
    {
        return response()->json($preview->move($unit, $request->fromNight(), $request->roomTypeId(), $request->wantsTargets()));
    }

    public function moveStayPreview(MoveUnitStayPreviewRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, UnitActionPreview $preview, ReservationRefusals $refusals): JsonResponse
    {
        $target = $request->target($property);

        if ($target === null) {
            return response()->json(UnitMoveStayPreviewData::refused($refusals->message($request->filled('bed_id') ? AssignmentResult::REFUSAL_BED_NOT_FOUND : AssignmentResult::REFUSAL_ROOM_NOT_FOUND)));
        }

        return response()->json($preview->moveStay($unit, $request->arrival(), $request->departure(), $target));
    }

    /**
     * Check one unit in and, with Collect now, take the taxes flagged for check-in and the security deposit. A
     * refused payment saves nothing, not even the check-in, and goes back to the Dialog as an error on the method or
     * reference, so the same form can be sent again.
     */
    public function checkIn(CheckInUnitRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, CheckInAndCollect $checkInAndCollect, CheckInEndedStay $checkInEndedStay, ReservationRefusals $refusals, PaymentRefusals $paymentRefusals): RedirectResponse
    {
        $choice = $request->endedStayChoice();
        $result = $choice === null
            ? $checkInAndCollect($request->user(), $unit, $request->nationality(), $request->withoutCard(), $request->creditOverrideReason(), $request->collectNow())
            : $checkInEndedStay($request->user(), $unit, $choice, $request->arrivedAt(), $request->nationality(), $request->withoutCard(), $request->creditOverrideReason(), $request->collectNow());
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->stay->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->stay->refusal, canOverrideCard: $request->user()->can(PermissionEnum::FrontDeskCheckInWithoutCard->value)));
        }

        if ($result->paymentRefusal !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('The payment was refused, so the guest is not checked in yet.')]);

            return back(fallback: $page)->withErrors($paymentRefusals->errors($result->paymentRefusal));
        }

        $roomQrPin = IssueRoomQrSession::pullIssuedPin($unit->id);

        if ($roomQrPin !== null) {
            Inertia::flash('roomQrPin', ['unitId' => $unit->id, 'pin' => $roomQrPin]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Unit checked in.')]);

        return back(fallback: $page);
    }

    /**
     * Check in the chosen units of a group, each taking its own Collect now payments. A refused unit does not stop the
     * others: it shows on its own row, as an error keyed `units.{id}`. A refused payment leaves its unit Confirmed.
     */
    public function checkInAll(CheckInAllRequest $request, Property $property, Reservation $reservation, CheckInAllUnits $checkInAllUnits, ReservationRefusals $refusals, PaymentRefusals $paymentRefusals): RedirectResponse
    {
        $results = $checkInAllUnits($request->user(), $reservation, $request->unitIds(), $request->withoutCard(), $request->endedStayChoice(), $request->arrivedAt(), $request->collectNow());
        $refused = array_filter($results, fn (CheckInAndCollectResult $result): bool => $result->stay->isRefused() || $result->paymentRefusal !== null);
        $done = count($results) - count($refused);
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($refused === []) {
            Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count unit checked in.|:count units checked in.', $done)]);

            return back(fallback: $page);
        }

        $canOverrideCard = $request->user()->can(PermissionEnum::FrontDeskCheckInWithoutCard->value);
        $errors = [];

        foreach ($refused as $unitId => $result) {
            $errors['units.'.$unitId] = $result->stay->isRefused()
                ? array_values($refusals->unitErrors((string) $result->stay->refusal, canOverrideCard: $canOverrideCard))[0]
                : __('The payment was refused: :reason', ['reason' => $paymentRefusals->message((string) $result->paymentRefusal)]);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => __(':done checked in, :refused refused.', ['done' => $done, 'refused' => count($refused)])]);

        return back(fallback: $page)->withErrors($errors);
    }

    /**
     * Check one unit out, after collecting the balance and giving back the security deposit when the form asks for
     * them. A refusal at any step writes nothing.
     */
    public function checkOut(CheckOutUnitRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, CheckOutAndRefund $checkOutAndRefund, CheckOutOverdueStay $checkOutOverdueStay, ReservationRefusals $refusals): RedirectResponse
    {
        $result = ($request->stayedLastNight() ? $checkOutOverdueStay : $checkOutAndRefund)($request->user(), $unit, $request->refundAmount(), $request->collectBalance(), $request->string('idempotency_key')->toString(), $request->damage());

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Unit checked out.'), rooms: $result->rooms);
    }

    /**
     * Check one unit out before its departure date: the early departure fee, the payment, the deposit refund and the
     * check-out in one step. A refusal at any step writes nothing.
     */
    public function earlyCheckOut(CheckOutUnitRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, EarlyCheckOut $earlyCheckOut, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $earlyCheckOut($request->user(), $unit, $request->doNotCharge(), $request->reason(), $request->expectedFee(), $request->refundAmount(), $request->collectBalance(), $request->string('idempotency_key')->toString(), $request->leftYesterday(), $request->damage());

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Unit checked out early.'), $result->stayEffects?->note(), rooms: $result->rooms, warn: (bool) $result->stayEffects?->needsCheck());
    }

    public function checkOutAsDayUse(CheckOutAsDayUseRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, CheckOutAsDayUse $checkOut, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $checkOut($request->user(), $unit, $request->start(), $request->end(), $request->amount(), $request->reason(), $request->refundAmount(), $request->collectBalance(), $request->string('idempotency_key')->toString(), $request->damage(), $request->ratePlanId(), $request->noPlan());

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Unit checked out as day use.'), $result->stayEffects?->note(), rooms: $result->rooms, warn: (bool) $result->stayEffects?->needsCheck());
    }

    public function checkOutAsDayUsePreview(CheckOutAsDayUseRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, CheckOutAsDayUseQuote $quote): JsonResponse
    {
        return response()->json($quote->preview($unit, $request->user(), $request->start(), $request->end(), $request->amount(), $request->reason(), $request->ratePlanId(), $request->noPlan()));
    }

    /**
     * Late check-out: a later departure time and its policy fee.
     */
    public function lateCheckOut(LateCheckOutRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, ExtendDepartureTime $extendDepartureTime, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $extendDepartureTime($request->user(), $unit, $request->string('new_time')->toString(), $request->doNotCharge(), $request->reason(), $request->expectedFee());

        if ($result->refusal === UnitStayResult::REFUSAL_ROOM_NOT_FREE) {
            return back(fallback: route('reservations.show', ['property' => $property, 'reservation' => $reservation]))
                ->withErrors(['new_time' => __('A day use starts in this room before that time. Choose an earlier time.')]);
        }

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Departure time extended.'));
    }

    /**
     * Cancel one unit and post the cancellation fee. A refusal goes back to the Dialog as an error.
     */
    public function cancel(CancelUnitRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, CancelUnitAndRefund $cancelUnit, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $cancelUnit($request->user(), $unit, $request->user()->can(PermissionEnum::PaymentRefund->value), $request->doNotCharge(), $request->reason(), $request->expectedFee(), $request->boolean('remove_add_ons'), $request->cancelledOnOta());

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Unit cancelled.'));
    }

    /**
     * Cancel the ticked units of the reservation, all or nothing. A refusal cancels nothing and goes back to the
     * Dialog, keyed to the form field it belongs to, with the room it came from.
     */
    public function cancelAll(CancelReservationRequest $request, Property $property, Reservation $reservation, CancelUnitsAndRefund $cancelUnits, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $cancelUnits($request->user(), $reservation, $request->unitIds(), $request->user()->can(PermissionEnum::PaymentRefund->value), $request->doNotCharge(), $request->reason(), $request->boolean('remove_add_ons'), $request->expectedFees(), $request->cancelledOnOta());
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->isRefused()) {
            $errors = $result->refusal === CancelUnitsResult::REFUSAL_NO_UNITS
                ? ['unit_ids' => __('Tick at least one room to cancel.')]
                : array_map(
                    fn (string $message): string => $result->failedRoom === null ? $message : $result->failedRoom.': '.$message,
                    $refusals->unitErrors((string) $result->refusal),
                );

            return back(fallback: $page)->withErrors($errors);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count room cancelled.|:count rooms cancelled.', $result->cancelled)]);

        return back(fallback: $page);
    }

    /**
     * Put a unit that checked in during the open business date back to Confirmed, with a reason.
     */
    public function undoCheckIn(UnitUndoRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, UndoCheckIn $undoCheckIn, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $undoCheckIn($request->user(), $unit, $request->string('reason')->toString());

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Check-in undone.'));
    }

    /**
     * Put a unit that checked out during the open business date back to CheckedIn and reopen its folios, with a
     * reason.
     */
    public function undoCheckOut(UnitUndoRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, UndoCheckOut $undoCheckOut, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $undoCheckOut($request->user(), $unit, $request->string('reason')->toString());

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Check-out undone.'));
    }

    /**
     * Mark one unit as a no-show and post the no-show fee.
     */
    public function noShow(UnitPolicyFeeRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, MarkNoShow $markNoShow, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $markNoShow($request->user(), $unit, $request->doNotCharge(), $request->reason(), $request->expectedFee(), $request->boolean('remove_add_ons'));

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Unit marked as a no-show.'));
    }

    /**
     * Move a cancelled or no-show unit back to Confirmed, priced again.
     */
    public function reinstate(ReinstateUnitRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, ReinstateUnit $reinstateUnit, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $reinstateUnit($request->user(), $unit, $request->string('reason')->toString());

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Unit reinstated. Assign its rooms again.'), $result->stayEffects?->note(), warn: $result->stayEffects?->needsCheck() ?? false);
    }

    /**
     * Change the arrival and departure of a unit. A shorter stay posts the early departure fee.
     */
    public function changeDates(ChangeUnitDatesRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, ChangeUnitDates $changeUnitDates, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $changeUnitDates(
            $request->user(),
            $unit,
            $request->arrival(),
            $request->departure(),
            $request->doNotCharge(),
            $request->reason(),
            $request->expectedFee(),
            $request->restrictionOverrideReason(),
            allowArrivedEarlier: true,
            choices: $request->stayChoices(),
        );

        if ($result->choiceRefusal !== null) {
            return back(fallback: route('reservations.show', ['property' => $property, 'reservation' => $reservation]))->withErrors($result->choiceRefusal->errors());
        }

        $note = $this->notes([
            $result->unassignedNights > 0 ? trans_choice(':count added night needs a room.|:count added nights need a room.', $result->unassignedNights) : null,
            $result->stayEffects->note(),
        ]);

        return $this->respond($property, $reservation, $result->refusal, $refusals, __('Dates changed.'), $note, warn: $result->stayEffects->needsCheck());
    }

    /**
     * What Change dates does to each picked unit of the reservation, read only.
     */
    public function groupDatesPreview(ChangeGroupDatesRequest $request, Property $property, Reservation $reservation, GroupDatesPreview $preview): JsonResponse
    {
        return response()->json($preview->preview($reservation, $request->unitIds(), $request->arrival(), $request->departure(), $request->user()->can(PermissionEnum::FacilitiesBook->value)));
    }

    /**
     * Give the picked units the same dates, all or nothing. A refusal names the unit.
     */
    public function changeGroupDates(ChangeGroupDatesRequest $request, Property $property, Reservation $reservation, ChangeGroupDates $changeGroupDates, ReservationRefusals $refusals): RedirectResponse
    {
        $result = $changeGroupDates($request->user(), $reservation, $request->unitIds(), $request->arrival(), $request->departure(), $request->restrictionOverrideReason(), $request->stayChoices());
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($result->choiceRefusal !== null) {
            return back(fallback: $page)->withErrors($result->choiceRefusal->errors());
        }

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->groupDatesErrors((string) $result->refusal, $result->failedUnit, $request->user()->can(PermissionEnum::RatesOverrideRestrictions->value)));
        }

        $note = $this->notes([
            $result->unassignedUnits > 0 ? trans_choice(':count unit needs a room.|:count units need a room.', $result->unassignedUnits) : null,
            $result->stayEffects->note(),
        ]);
        $message = trans_choice('Dates changed on :count unit.|Dates changed on :count units.', $result->changed);
        Inertia::flash('toast', ['type' => $result->stayEffects->needsCheck() ? 'warning' : 'success', 'message' => $note === null ? $message : $message.' '.$note]);

        return back(fallback: $page);
    }

    /**
     * Move a unit to another room or bed from a night onward. A refusal goes back to the Dialog as an error on the
     * field it belongs to.
     */
    public function move(MoveUnitRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, MoveUnit $moveUnit, ReservationRefusals $refusals): RedirectResponse
    {
        $target = $request->target($property);
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($target === null) {
            return back(fallback: $page)->withErrors($refusals->unitErrors($request->filled('bed_id') ? AssignmentResult::REFUSAL_BED_NOT_FOUND : AssignmentResult::REFUSAL_ROOM_NOT_FOUND));
        }

        $result = $moveUnit($request->user(), $unit, $target, $request->fromNight(), $request->string('reason')->toString());

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal, $result->date));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Unit moved.')]);

        return back(fallback: $page);
    }

    /**
     * Move a Confirmed unit to new dates and a room or bed in one step (the Timeline drag). A refusal saves nothing and
     * goes back to the Dialog as an error on the field it belongs to.
     */
    public function moveStay(MoveUnitStayRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, MoveUnitStay $moveUnitStay, ReservationRefusals $refusals): RedirectResponse
    {
        $target = $request->target($property);
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($target === null) {
            return back(fallback: $page)->withErrors($refusals->unitErrors($request->filled('bed_id') ? AssignmentResult::REFUSAL_BED_NOT_FOUND : AssignmentResult::REFUSAL_ROOM_NOT_FOUND));
        }

        $result = $moveUnitStay($request->user(), $unit, $request->arrival(), $request->departure(), $target, $request->reason(), $request->restrictionOverrideReason());

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->unitErrors((string) $result->refusal, $result->date, canOverrideRestrictions: $request->user()->can(PermissionEnum::RatesOverrideRestrictions->value)));
        }

        $note = $result->stayEffects?->note();
        Inertia::flash('toast', ['type' => $result->stayEffects?->needsCheck() ? 'warning' : 'success', 'message' => $note === null ? __('Stay moved.') : __('Stay moved.').' '.$note]);

        return back(fallback: $page);
    }

    /**
     * @param  list<string>  $rooms  The rooms a refusal names (`UnitStayResult::$rooms`).
     */
    private function respond(Property $property, Reservation $reservation, ?string $refusal, ReservationRefusals $refusals, string $message, ?string $note = null, array $rooms = [], bool $warn = false): RedirectResponse
    {
        $page = route('reservations.show', ['property' => $property, 'reservation' => $reservation]);

        if ($refusal !== null) {
            return back(fallback: $page)->withErrors($refusals->unitErrors($refusal, canOverrideRestrictions: request()->user()->can(PermissionEnum::RatesOverrideRestrictions->value), rooms: $rooms));
        }

        Inertia::flash('toast', ['type' => $warn ? 'warning' : 'success', 'message' => $note === null ? $message : $message.' '.$note]);

        return back(fallback: $page);
    }

    /**
     * The notes after a change, in one sentence run, or null when there are none.
     *
     * @param  list<string|null>  $notes
     */
    private function notes(array $notes): ?string
    {
        $notes = array_values(array_filter($notes, fn (?string $note): bool => $note !== null));

        return $notes === [] ? null : implode(' ', $notes);
    }
}
