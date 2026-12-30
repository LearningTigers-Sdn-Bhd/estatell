<?php

namespace App\Actions\FrontDesk;

use App\Actions\Facilities\CancelFacilityBookings;
use App\Actions\Folio\RemoveRoundingWithoutCharges;
use App\Actions\Reservations\SyncReservationStatus;
use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\UnitStatus;
use App\Enums\WebhookEvent;
use App\Events\ReservationChanged;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Catalogues\CancellationPolicy;
use App\Services\Catalogues\PolicyChargeCalculator;
use App\Services\NightAudit\CurrentBusinessDate;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class CancelUnit
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private CancellationPolicy $cancellationPolicy,
        private PolicyChargeCalculator $policyChargeCalculator,
        private PostUnitPolicyFee $postUnitPolicyFee,
        private RemoveUnpostedAddOns $removeUnpostedAddOns,
        private ReleaseUnitRooms $releaseUnitRooms,
        private SyncReservationStatus $syncReservationStatus,
        private CancelFacilityBookings $cancelFacilityBookings,
        private RemoveRoundingWithoutCharges $removeRoundingWithoutCharges,
    ) {}

    /**
     * Cancel one Confirmed unit: set `UnitStatus::Cancelled`, post the cancellation policy fee and sync the
     * reservation status. The unit row is locked first, so a double click cannot cancel it twice. Every check runs
     * before the first write, so a refusal writes and logs nothing. The nights stay as history with their prices, and
     * their rooms and beds are released (`ReleaseUnitRooms`).
     *
     * The fee comes from `PolicyChargeCalculator` on the business date, under the terms an online booking saved or
     * otherwise the live policy (`CancellationPolicy`), and posts through `PostUnitPolicyFee`.
     * `$expectedFee` is the fee the form showed (a decimal string): when it differs from the fee now, the Action
     * refuses with `fee_changed`. `$doNotCharge` posts no fee and needs a `$reason`; the route passes it only for a
     * user with `front-desk.waive-fees`. `$removeAddOns` deletes the unit's unposted add-ons with
     * `RemoveUnpostedAddOns`; a posted add-on stays, and the correction is `ReverseLine`.
     * A rounding with no charge left on its folio goes too (`RemoveRoundingWithoutCharges`).
     * `$cancelledOnOta` is logged only: staff said that the OTA already cancelled the room (`OtaCancelNotice`).
     * Permissions are checked by the route. See docs/18-front-desk/01-check-in-and-check-out.md.
     */
    public function __invoke(?User $actor, ReservationUnit $unit, bool $doNotCharge = false, ?string $reason = null, ?string $expectedFee = null, bool $removeAddOns = false, bool $cancelledOnOta = false): UnitStayResult
    {
        return DB::transaction(function () use ($actor, $unit, $doNotCharge, $reason, $expectedFee, $removeAddOns, $cancelledOnOta): UnitStayResult {
            $locked = ReservationUnit::query()->lockForUpdate()->findOrFail($unit->id);

            if (! $locked->status->canTransitionTo(UnitStatus::Cancelled)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
            }

            $businessDate = $this->currentBusinessDate->date($locked->property);

            if ($businessDate === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $reason = filled($reason) ? trim((string) $reason) : null;

            if ($doNotCharge && $reason === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_REASON_REQUIRED);
            }

            $policy = $this->cancellationPolicy->forReservation($locked->property_id, $locked->reservation_id);

            if ($policy === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_POLICY_NOT_FOUND);
            }

            $charge = $this->policyChargeCalculator->calculate($policy, $locked);
            $feeAmount = (string) $charge->amount->getAmount();
            $postsFee = ! $doNotCharge && ! $charge->isFree();

            if ($postsFee && $expectedFee !== null && ! BigDecimal::of($expectedFee)->isEqualTo($feeAmount)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_FEE_CHANGED);
            }

            $feeLine = null;

            if ($postsFee) {
                $posted = ($this->postUnitPolicyFee)($actor, $locked, $policy, $charge->amount, __('Cancellation fee'), 'cancel', $businessDate->toDateString());

                if ($posted->isRefused()) {
                    return UnitStayResult::refused((string) $posted->refusal);
                }

                $feeLine = $posted->line();
            }

            $removedAddOnIds = $removeAddOns ? ($this->removeUnpostedAddOns)($actor, $locked) : [];

            $released = ($this->releaseUnitRooms)($locked);

            $locked->status = UnitStatus::Cancelled;
            $locked->save();
            event(ReservationChanged::forUnit($locked));

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.unit_cancelled')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'fee' => $feeAmount,
                    'fee_folio_line_id' => $feeLine?->id,
                    'did_not_charge' => $doNotCharge,
                    'within_free_window' => $charge->withinFreeWindow,
                    'reason' => $reason,
                    'cancelled_on_ota' => $cancelledOnOta,
                    'removed_add_on_ids' => $removedAddOnIds,
                    'released_room_ids' => $released['room_ids'],
                    'released_bed_ids' => $released['bed_ids'],
                    'business_date' => $businessDate->toDateString(),
                ])
                ->log('Unit cancelled');

            $this->cancelFacilityBookings->forEndedReservation($actor, $locked->reservation);

            ($this->removeRoundingWithoutCharges)($actor, $locked, $businessDate->toDateString());

            ($this->syncReservationStatus)($locked->reservation);

            app(TriggerWebhook::class)(WebhookEvent::BookingCancelled, $locked->property_id, Reservation::class, $locked->reservation_id);

            return UnitStayResult::done($locked, $postsFee ? $feeAmount : '0.00');
        });
    }
}
