<?php

namespace App\Services\Payments;

use App\Models\FolioLine;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Packages\TripReceipt;
use Brick\Math\BigDecimal;
use InvalidArgumentException;

/**
 * Reads a payment and gathers what its receipt shows. The amounts come from the ledger: the surcharge is the
 * surcharge charge line, its tax the line's tax children, and the amount paid on the bill is the total collected
 * minus both. It writes nothing. See docs/14-payments/01-payments-and-refunds.md#receipt.
 */
class PaymentReceipt
{
    public function __construct(private TripReceipt $tripReceipt) {}

    /**
     * The payments of a reservation that have a receipt (every payment that is not a refund or an Old system payment), in id order, for the
     * reservation page's Print receipts. See docs/12-reservations/06-reservation-page.md#header.
     *
     * @return list<int>
     */
    public function paymentIdsFor(Reservation $reservation): array
    {
        return array_values(Payment::query()
            ->where('property_id', $reservation->property_id)
            ->whereNull('refund_of_id')
            ->whereNotNull('receipt_number')
            ->whereHas('folio', fn ($folios) => $folios->where('reservation_id', $reservation->id))
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all());
    }

    /**
     * The receipt of a payment. A share of a whole trip payment gives the one receipt of that payment, from the trip lodge,
     * whichever share is asked for: who paid, when and how come from the trip lodge's own share, or the first one when it has none.
     *
     * @throws InvalidArgumentException for a refund, which has no receipt
     */
    public function forPayment(Payment $payment): ReceiptDocument
    {
        if ($payment->refund_of_id !== null || $payment->receipt_number === null) {
            throw new InvalidArgumentException('A refund has no receipt.');
        }

        $trip = $payment->trip;
        $payments = $trip === null ? $payment->newCollection([$payment]) : $this->tripReceipt->shares($payment);
        $payments->loadMissing(['folio.property.settings', 'folio.reservation.booker', 'folio.event:id,number,starts_on,ends_on', 'folio.payerGuest', 'folio.payerCompany', 'paymentMethod', 'receiver', 'folioLine', 'surchargeLine.children']);
        $main = $payments->first(fn (Payment $share): bool => $share->folio->reservation_id === $trip?->lead_reservation_id) ?? $payments->firstOrFail();
        $folio = $main->folio;
        $property = $trip->property ?? $folio->property;
        $timeZone = $property->settings->time_zone ?? config('app.timezone');
        $paid = $total = BigDecimal::zero();
        $surcharge = $surchargeTax = null;
        $shares = [];

        foreach ($payments as $share) {
            [$fee, $feeTax] = $this->surcharge($share->surchargeLine);
            $amount = BigDecimal::of($share->amount)->minus($fee ?? '0')->minus($feeTax ?? '0');
            $paid = $paid->plus($amount);
            $total = $total->plus($share->amount);
            $surcharge = $fee === null ? $surcharge : BigDecimal::of($surcharge ?? '0')->plus($fee);
            $surchargeTax = $feeTax === null ? $surchargeTax : BigDecimal::of($surchargeTax ?? '0')->plus($feeTax);

            $stay = $share->folio->reservation;
            $dayTrip = $share->folio->event;

            if ($trip !== null && ($stay !== null || $dayTrip !== null)) {
                $shares[] = new ReceiptShare(
                    propertyName: $share->folio->property->name,
                    reservationReference: $stay->reference ?? (string) $dayTrip?->number,
                    stay: $stay === null ? $this->tripReceipt->dayTripText($dayTrip) : $this->tripReceipt->stayText($stay),
                    amount: (string) $amount->toScale(2),
                );
            }
        }

        return new ReceiptDocument(
            issuer: $property,
            receiptNumber: (string) $main->receipt_number,
            postingDate: $main->folioLine->posting_date->format('j M Y'),
            receivedAt: $main->received_at->setTimezone($timeZone)->format('j M Y, H:i'),
            payerName: $folio->payerGuest->full_name ?? $folio->payerCompany->name ?? $folio->reservation->booker->full_name ?? '',
            reservationReference: $folio->reservation->reference ?? $folio->event->number ?? '',
            folioNumber: $folio->number,
            method: $main->paymentMethod->name,
            reference: $main->reference,
            purpose: $main->purpose->label(),
            currency: $property->settings?->currency->getCurrencyCode() ?? '',
            amountPaid: (string) $paid->toScale(2),
            surcharge: $surcharge === null ? null : (string) $surcharge->toScale(2),
            surchargeTax: $surchargeTax === null ? null : (string) $surchargeTax->toScale(2),
            total: (string) $total->toScale(2),
            receivedBy: $main->receiver->name ?? __('Booking Engine'),
            receivedOn: $main->received_on->isSameDay($main->folioLine->posting_date) ? null : $main->received_on->format('j M Y'),
            notes: $main->notes,
            trip: $trip === null ? null : $this->tripReceipt->tripText($trip),
            shares: $shares,
        );
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function surcharge(?FolioLine $line): array
    {
        if ($line === null) {
            return [null, null];
        }

        $tax = $line->children->reduce(fn (BigDecimal $sum, FolioLine $child): BigDecimal => $sum->plus($child->amount), BigDecimal::zero());

        return [(string) $line->amount, (string) $tax->toScale(2)];
    }
}
