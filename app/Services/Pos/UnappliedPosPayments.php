<?php

namespace App\Services\Pos;

use App\Enums\PosDynamicQrStatus;
use App\Enums\PosOnlinePaymentStatus;
use App\Enums\PosOrderStatus;
use App\Enums\PosPaymentDirection;
use App\Enums\PosPaymentStatus;
use App\Enums\PosTenderType;
use App\Models\PosDynamicQr;
use App\Models\PosOnlinePayment;
use App\Models\PosOrder;
use App\Models\Property;
use Brick\Math\BigDecimal;

/**
 * Money Curlec took that no POS bill used, so staff must refund it: an online payment flagged `Unapplied`, and a paid
 * dynamic DuitNow QR whose check closed (settled another way, voided or merged) with no DuitNow payment of its amount.
 * Reads only.
 */
class UnappliedPosPayments
{
    /**
     * @return list<array{type: string, id: int, orderId: int, orderNumber: string|null, outletName: string, amount: string, reference: string, paidAt: string|null}>
     */
    public function for(Property $property, ?int $orderId = null): array
    {
        $online = PosOnlinePayment::query()
            ->where('property_id', $property->id)
            ->where('status', PosOnlinePaymentStatus::Unapplied->value)
            ->when($orderId !== null, fn ($query) => $query->where('pos_order_id', $orderId))
            ->with(['order', 'outlet'])
            ->orderBy('id')
            ->get()
            ->map(fn (PosOnlinePayment $payment): array => $this->row('online', $payment->id, $payment->order, $payment->outlet->name, (string) BigDecimal::of($payment->amount)->plus($payment->tip_amount)->toScale(2), $payment->gateway_payment_id ?? $payment->gateway_order_id, $payment->paid_at?->toIso8601String()));

        $dynamic = PosDynamicQr::query()
            ->where('pos_dynamic_qrs.property_id', $property->id)
            ->where('status', PosDynamicQrStatus::Paid->value)
            ->when($orderId !== null, fn ($query) => $query->where('pos_order_id', $orderId))
            ->whereHas('order', fn ($query) => $query->where('status', '!=', PosOrderStatus::Open->value))
            ->whereNotExists(fn ($query) => $query->from('pos_order_payments')
                ->whereColumn('pos_order_payments.pos_order_id', 'pos_dynamic_qrs.pos_order_id')
                ->whereColumn('pos_order_payments.amount', 'pos_dynamic_qrs.amount')
                ->where('tender_type', PosTenderType::DuitNowQr->value)
                ->where('direction', PosPaymentDirection::In->value)
                ->where('pos_order_payments.status', PosPaymentStatus::Captured->value))
            ->with(['order.outlet'])
            ->orderBy('id')
            ->get()
            ->map(fn (PosDynamicQr $qr): array => $this->row('duitnow', $qr->id, $qr->order, $qr->order->outlet->name, $qr->amount, $qr->gateway_payment_id ?? $qr->provider_qr_id, $qr->paid_at?->toIso8601String()));

        return [...$online->values()->all(), ...$dynamic->values()->all()];
    }

    /**
     * @return array{type: string, id: int, orderId: int, orderNumber: string|null, outletName: string, amount: string, reference: string, paidAt: string|null}
     */
    private function row(string $type, int $id, PosOrder $order, string $outletName, string $amount, string $reference, ?string $paidAt): array
    {
        return ['type' => $type, 'id' => $id, 'orderId' => $order->id, 'orderNumber' => $order->order_number, 'outletName' => $outletName, 'amount' => $amount, 'reference' => $reference, 'paidAt' => $paidAt];
    }
}
