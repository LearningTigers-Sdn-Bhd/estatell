<?php

namespace App\Services\Pos;

use App\Enums\PaymentMode;
use App\Enums\PosKitchenStatus;
use App\Enums\PosOnlinePaymentStatus;
use App\Enums\PosOrderLineKind;
use App\Enums\PosOrderStatus;
use App\Enums\PosQrSessionKind;
use App\Models\PosOnlinePayment;
use App\Models\PosOrder;
use App\Models\PosOrderDiscount;
use App\Models\PosOrderLine;
use App\Models\PosOutlet;
use App\Models\PosQrSession;
use App\Services\Payments\CurlecGateway;

/**
 * Read-only view of a seated Table QR or unlocked Room QR guest's current open check, including itemized lines,
 * totals, applied promotions/discounts, and whether online self-payment (Pay-at-Table) and tipping are available.
 */
class QrCheckSummary
{
    public function __construct(private CurlecGateway $gateway) {}

    public function hasSettledPayment(PosQrSession $session): bool
    {
        return PosOrder::query()
            ->where('property_id', $session->property_id)
            ->where('pay_first_qr_session_id', $session->id)
            ->where('status', PosOrderStatus::Settled->value)
            ->exists() || PosOnlinePayment::query()
            ->where('property_id', $session->property_id)
            ->where('pos_qr_session_id', $session->id)
            ->where('status', PosOnlinePaymentStatus::Paid->value)
            ->whereRelation('order', 'status', PosOrderStatus::Settled->value)
            ->exists();
    }

    public function openOrderFor(PosQrSession $session, ?PosOutlet $outlet = null): ?PosOrder
    {
        $query = PosOrder::query()
            ->where('property_id', $session->property_id)
            ->where('status', PosOrderStatus::Open->value);

        if ($session->kind === PosQrSessionKind::Table) {
            $query->where('pos_outlet_id', $session->pos_outlet_id)
                ->where('pos_table_id', $session->pos_table_id);
        } else {
            if ($outlet === null || $session->reservation_unit_id === null) {
                return null;
            }

            $query->where('pos_outlet_id', $outlet->id)
                ->where('reservation_unit_id', $session->reservation_unit_id);
        }

        return $query
            ->with(['lines.modifiers', 'discounts', 'outlet'])
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forSession(PosQrSession $session, ?PosOutlet $outlet = null): ?array
    {
        $order = $this->openOrderFor($session, $outlet);

        if ($order === null) {
            return null;
        }

        $liveLines = $order->lines->filter(
            fn (PosOrderLine $line): bool => $line->kitchen_status !== PosKitchenStatus::Voided
                && $line->line_kind !== PosOrderLineKind::PackagingFee,
        );

        if ($liveLines->isEmpty()) {
            return null;
        }

        $session->loadMissing('property.settings');
        $targetOutlet = $order->outlet;
        $mode = $session->property->settings->concierge_test_payments_enabled ? PaymentMode::Test : PaymentMode::Live;
        $hasOnlineMethod = $targetOutlet->paymentMethods()->where('active', true)->exists();
        $canPayOnline = $targetOutlet->qr_online_payment_enabled
            && $hasOnlineMethod
            && $this->gateway->isConfigured($mode)
            && (float) $order->grand_total > 0;

        return [
            'id' => $order->id,
            'orderNumber' => $order->order_number,
            'subtotal' => $order->subtotal,
            'discountTotal' => $order->discount_total,
            'serviceChargeTotal' => $order->service_charge_total,
            'taxTotal' => $order->tax_total,
            'grandTotal' => $order->grand_total,
            'promoCode' => $order->promo_code,
            'canPayOnline' => $canPayOnline,
            'awaitingPayment' => $order->pay_first_qr_session_id !== null,
            'tippingEnabled' => $targetOutlet->tipping_enabled,
            'tipPresets' => $targetOutlet->tip_presets ?? [5, 10, 15],
            'discounts' => array_values($order->discounts->map(fn (PosOrderDiscount $discount): array => [
                'name' => $discount->name,
                'amount' => $discount->amount,
            ])->all()),
            'lines' => array_values($liveLines->map(fn (PosOrderLine $line): array => [
                'id' => $line->id,
                'name' => $line->item_name.($line->variant_name !== '' && $line->variant_name !== 'Regular' ? ' · '.$line->variant_name : ''),
                'quantity' => rtrim(rtrim((string) $line->quantity, '0'), '.') ?: '1',
                'lineTotal' => $line->line_total,
                'status' => $line->kitchen_status->value,
                'modifiers' => array_values($line->modifiers->map(fn ($mod): string => $mod->option_name)->all()),
            ])->all()),
        ];
    }
}
