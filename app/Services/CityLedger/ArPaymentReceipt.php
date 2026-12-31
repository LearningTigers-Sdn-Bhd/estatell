<?php

namespace App\Services\CityLedger;

use App\Models\ArAllocation;
use App\Models\ArPayment;
use Brick\Math\BigDecimal;

/**
 * Reads an AR payment and gathers what its receipt shows: the company, the method,
 * reference, date, amount, who received it and, for an agent trip, the part of each property. It writes nothing. See docs/15-city-ledger/03-ar-payments.md#pages.
 */
class ArPaymentReceipt
{
    public function forPayment(ArPayment $payment): ArReceiptDocument
    {
        $payment->loadMissing(['property.settings', 'company:id,name', 'paymentMethod:id,name', 'receiver:id,name']);

        return new ArReceiptDocument(
            receiptNumber: (string) $payment->receipt_number,
            receivedOn: $payment->received_on->format('j M Y'),
            companyName: $payment->company->name,
            method: $payment->paymentMethod->name,
            reference: $payment->reference,
            notes: $payment->notes,
            currency: $payment->property->settings?->currency->getCurrencyCode() ?? '',
            total: (string) $payment->amount,
            receivedBy: $payment->receiver->name,
            isVoid: $payment->voided_at !== null,
            lines: $this->lines($payment),
        );
    }

    /**
     * What the payment covers now, when it is matched to the invoice of an agent trip: each invoice with the part of each
     * property, then the credit left. The lines add up to the payment. Any other payment has none.
     *
     * @return list<ArReceiptLine>
     */
    private function lines(ArPayment $payment): array
    {
        $allocations = $payment->allocations()->active()->with(['invoice:id,number', 'shares' => fn ($shares) => $shares->orderBy('id'), 'shares.property:id,name'])->orderBy('id')->get();

        if ($allocations->every(fn (ArAllocation $allocation): bool => $allocation->shares->isEmpty())) {
            return [];
        }

        $lines = [];
        $left = BigDecimal::of($payment->amount);

        foreach ($allocations as $allocation) {
            $left = $left->minus($allocation->amount);

            if ($allocation->shares->isEmpty()) {
                $lines[] = new ArReceiptLine($allocation->invoice->number, $payment->property->name, $allocation->amount);
            }

            foreach ($allocation->shares as $share) {
                $lines[] = new ArReceiptLine($allocation->invoice->number, $share->property->name, $share->amount);
            }
        }

        if ($left->isPositive()) {
            $lines[] = new ArReceiptLine(null, $payment->property->name, (string) $left);
        }

        return $lines;
    }
}
