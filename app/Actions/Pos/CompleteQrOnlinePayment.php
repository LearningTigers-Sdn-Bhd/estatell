<?php

namespace App\Actions\Pos;

use App\Data\Pos\PosTenderInputData;
use App\Enums\PaymentMode;
use App\Enums\PosOnlinePaymentStatus;
use App\Enums\PosOrderStatus;
use App\Enums\PosTenderType;
use App\Models\PosOnlinePayment;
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
    public function __construct(private SettlePosOrder $settlePosOrder) {}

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

            if ($row->status !== PosOnlinePaymentStatus::Paid) {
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

        if (! $result->isRefused()) {
            activity()->performedOn($order)->event('pos.qr_online_payment_settled')
                ->withProperties([
                    'property_id' => $onlinePayment->property_id,
                    'gateway_order_id' => $gatewayOrderId,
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
