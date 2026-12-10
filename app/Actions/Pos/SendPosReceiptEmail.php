<?php

namespace App\Actions\Pos;

use App\Enums\PosKitchenStatus;
use App\Enums\PosOrderStatus;
use App\Enums\PosPaymentDirection;
use App\Enums\PosPaymentStatus;
use App\Models\PosOrder;
use App\Models\PosOrderLine;
use App\Models\PosOrderPayment;
use App\Models\Property;
use App\Models\User;
use App\Notifications\PosDigitalReceipt;
use App\Services\EInvoice\PosOrderReportLines;
use App\Services\Notifications\GuestEmailSender;
use App\Services\Notifications\MailActorResolver;
use App\Services\Pos\PosReceiptClaimQr;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;

/**
 * Emails a digital itemized receipt for a settled POS order to a guest email address, tagged with the property's
 * outbound mail context, and records an activity log entry.
 */
class SendPosReceiptEmail
{
    public function __construct(
        private PosOrderReportLines $reportLines,
        private PosReceiptClaimQr $claimQr,
        private GuestEmailSender $senders,
    ) {}

    public function __invoke(User $actor, Property $property, PosOrder $order, string $email): PosActionResult
    {
        if ($order->property_id !== $property->id) {
            return PosActionResult::refused('order_invalid');
        }

        if ($order->status !== PosOrderStatus::Settled) {
            return PosActionResult::refused('order_not_settled');
        }

        $property->loadMissing('settings');
        $order->loadMissing(['outlet', 'lines.modifiers', 'payments']);

        $lines = array_values($order->lines
            ->filter(fn (PosOrderLine $line): bool => $line->kitchen_status !== PosKitchenStatus::Voided)
            ->map(function (PosOrderLine $line): array {
                $name = $line->item_name;

                if ($line->variant_name !== '' && $line->variant_name !== 'Regular') {
                    $name .= ' · '.$line->variant_name;
                }

                $qty = rtrim(rtrim((string) $line->quantity, '0'), '.');

                return [
                    'label' => $name,
                    'quantity' => $qty === '' ? '0' : $qty,
                    'total' => $line->line_total,
                ];
            })
            ->all());

        $payments = array_values($order->payments
            ->filter(fn (PosOrderPayment $payment): bool => $payment->status === PosPaymentStatus::Captured && $payment->direction === PosPaymentDirection::In)
            ->map(fn (PosOrderPayment $payment): array => [
                'label' => $payment->tender_type->label(),
                'amount' => $payment->amount,
            ])
            ->all());

        $claimUrl = $order->order_type->value === 'sale' && $this->reportLines->reportable($order)
            ? $this->claimQr->url($order)
            : null;

        $notification = new PosDigitalReceipt(
            propertyName: $property->name,
            outletName: $order->outlet->name,
            orderNumber: $order->order_number ?? '#'.$order->id,
            currencyCode: $property->settings->currency->getCurrencyCode(),
            dateLabel: ($order->settled_at ?? $order->opened_at)->format('d M Y, H:i'),
            lines: $lines,
            subtotal: $order->subtotal,
            discountTotal: $order->discount_total,
            serviceChargeTotal: $order->service_charge_total,
            taxTotal: $order->tax_total,
            roundingAdjustment: $order->rounding_adjustment,
            grandTotal: $order->grand_total,
            payments: $payments,
            claimUrl: $claimUrl,
        );

        $notification->sender = $this->senders->for($property);

        Context::scope(
            fn () => Notification::route('mail', trim($email))->notify($notification),
            hidden: [MailActorResolver::PROPERTY_CONTEXT_KEY => $property->id],
        );

        activity()->performedOn($order)->causedBy($actor)->event('pos.receipt_emailed')
            ->withProperties([
                'property_id' => $property->id,
                'order_number' => $order->order_number,
                'recipient' => trim($email),
            ])
            ->log('POS receipt emailed');

        return PosActionResult::saved($order);
    }
}
