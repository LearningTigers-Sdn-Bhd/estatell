<?php

namespace App\Actions\Pos;

use App\Data\Pos\PosTenderInputData;
use App\Enums\PaymentMode;
use App\Enums\PosOnlinePaymentStatus;
use App\Enums\PosOrderStatus;
use App\Enums\PosTenderType;
use App\Models\PosOnlinePayment;
use App\Models\PosOrderPayment;
use App\Models\PosOutletPaymentMethod;
use App\Models\PosShift;
use Illuminate\Support\Facades\DB;

/**
 * Completes a verified Curlec online payment for a Table QR or Room QR check (either from the guest's verified
 * callback signature or from Curlec's `order.paid` webhook). Marks the `PosOnlinePayment` Paid and settles the open
 * POS order through `SettlePosOrder` (which fires any remaining lines, posts totals, and revokes the Table QR session).
 */
class CompleteQrOnlinePayment
{
    public function __construct(private SettlePosOrder $settlePosOrder, private AlertUnappliedPosPayments $alertUnapplied) {}

    /**
     * @param  array<string, mixed>|null  $rawPayload
     */
    public function __invoke(PaymentMode $mode, string $gatewayOrderId, string $gatewayPaymentId, ?array $rawPayload = null): PosActionResult
    {
        $onlinePayment = DB::transaction(function () use ($mode, $gatewayOrderId, $gatewayPaymentId, $rawPayload): ?PosOnlinePayment {
            $row = PosOnlinePayment::query()
                ->where('payment_mode', $mode->value)
                ->where('gateway_order_id', $gatewayOrderId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return null;
            }

            if (! in_array($row->status, [PosOnlinePaymentStatus::Paid, PosOnlinePaymentStatus::Unapplied, PosOnlinePaymentStatus::Resolved], true)) {
                $row->forceFill([
                    'status' => PosOnlinePaymentStatus::Paid,
                    'gateway_payment_id' => $gatewayPaymentId,
                    'paid_at' => now(),
                    'raw_payload' => $rawPayload ?? $row->raw_payload,
                ])->save();
            }

            return $row;
        });

        if ($onlinePayment === null) {
            return PosActionResult::refused('payment_invalid');
        }

        // Already flagged: never settle it later, since staff may have refunded the guest by now.
        if (in_array($onlinePayment->status, [PosOnlinePaymentStatus::Unapplied, PosOnlinePaymentStatus::Resolved], true)) {
            return PosActionResult::refused('online_payment_unapplied');
        }

        $result = $this->settle($onlinePayment, $gatewayPaymentId);
        $order = $onlinePayment->order->refresh();

        if (PosOrderPayment::query()->where('pos_order_id', $order->id)->where('reference', $gatewayPaymentId)->exists()) {
            return $result->isRefused() ? PosActionResult::replayed($order) : $result;
        }

        // The Night Audit passes on its own, so the webhook tries again.
        if ($result->refusal === 'business_date_auditing') {
            return $result;
        }

        // Only the call that flips Paid to Unapplied alerts, so the callback and the webhook tell staff once.
        $flagged = PosOnlinePayment::query()
            ->whereKey($onlinePayment->id)
            ->where('status', PosOnlinePaymentStatus::Paid->value)
            ->update(['status' => PosOnlinePaymentStatus::Unapplied->value]);

        if ($flagged === 1) {
            activity()->performedOn($order)->event('pos.qr_online_payment_unapplied')
                ->withProperties([
                    'property_id' => $onlinePayment->property_id,
                    'gateway_order_id' => $gatewayOrderId,
                    'gateway_payment_id' => $gatewayPaymentId,
                    'refusal' => $result->refusal,
                ])
                ->log('POS QR online payment not applied to the bill');

            ($this->alertUnapplied)($order, 'online', $onlinePayment->id);
        }

        return PosActionResult::refused('online_payment_unapplied');
    }

    private function settle(PosOnlinePayment $onlinePayment, string $gatewayPaymentId): PosActionResult
    {
        $onlinePayment->loadMissing(['property', 'outlet', 'order.shift.openedBy']);
        $order = $onlinePayment->order;

        if ($order->status === PosOrderStatus::Settled) {
            return PosActionResult::replayed($order);
        }

        $shift = $order->shift;

        if (! $shift instanceof PosShift || $shift->openedBy === null) {
            return PosActionResult::refused('shift_not_open');
        }

        $method = $this->resolveOnlineMethod($onlinePayment->pos_outlet_id);

        if ($method === null) {
            return PosActionResult::refused('payment_method_invalid');
        }

        $result = ($this->settlePosOrder)(
            $shift->openedBy,
            $onlinePayment->property,
            $order,
            [new PosTenderInputData(
                tenderType: $method->tender_type,
                amount: $onlinePayment->amount,
                paymentMethodId: $method->payment_method_id,
                reference: $gatewayPaymentId,
                tipAmount: $onlinePayment->tip_amount,
            )],
        );

        if (! $result->isRefused() && ! $result->replayed) {
            activity()->performedOn($order)->event('pos.qr_online_payment_settled')
                ->withProperties([
                    'property_id' => $onlinePayment->property_id,
                    'gateway_order_id' => $onlinePayment->gateway_order_id,
                    'gateway_payment_id' => $gatewayPaymentId,
                    'amount' => $onlinePayment->amount,
                    'tip_amount' => $onlinePayment->tip_amount,
                ])
                ->log('POS order settled via QR online payment');
        }

        return $result;
    }

    private function resolveOnlineMethod(int $outletId): ?PosOutletPaymentMethod
    {
        $methods = PosOutletPaymentMethod::query()
            ->where('pos_outlet_id', $outletId)
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ([PosTenderType::DuitNowQr, PosTenderType::EWallet, PosTenderType::Card] as $preferred) {
            $match = $methods->first(fn (PosOutletPaymentMethod $row): bool => $row->tender_type === $preferred);

            if ($match !== null) {
                return $match;
            }
        }

        return $methods->first(fn (PosOutletPaymentMethod $row): bool => $row->tender_type !== PosTenderType::RoomCharge);
    }
}
