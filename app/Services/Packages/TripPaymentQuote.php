<?php

namespace App\Services\Packages;

use App\Actions\Packages\PayTripResult;
use App\Actions\Payments\PaymentResult;
use App\Data\Packages\TripPaymentQuoteData;
use App\Data\Packages\TripPaymentShareData;
use App\Models\Event;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Services\Payments\PaymentQuote;
use Brick\Math\BigDecimal;

/**
 * Quotes one payment for a whole trip before it is recorded: the share of each booking, the surcharges with their tax
 * and the total to collect. The shares come from `TripPaymentPlanner`, like the ones `PayTrip` records. It writes
 * nothing. See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class TripPaymentQuote
{
    public function __construct(
        private TripPaymentPlanner $tripPaymentPlanner,
        private PaymentQuote $paymentQuote,
        private TripPaymentRefusals $tripPaymentRefusals,
    ) {}

    public function quote(User $actor, Property $property, Reservation $reservation, PaymentMethod $method, string $amount): TripPaymentQuoteData
    {
        if (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $amount) !== 1 || BigDecimal::of($amount)->isZero()) {
            return $this->refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
        }

        $trip = Trip::query()->find($reservation->packageStay?->package_group_id);

        if ($trip === null) {
            return $this->refused(PayTripResult::REFUSAL_NOT_IN_TRIP);
        }

        $plan = $this->tripPaymentPlanner->plan($actor, $property, $reservation, $trip, $method, $amount);

        if ($plan->refusal !== null) {
            return $this->refused($plan->refusal, $plan->lodgeName);
        }

        $surcharge = $tax = $total = BigDecimal::zero();

        foreach ($plan->taking() as $index => $share) {
            $stay = $plan->stays[$index];
            $quote = $stay['booking'] instanceof Event
                ? $this->paymentQuote->quoteFor($stay['lodge'], $stay['booking']->payerGuest?->nationality_code, $stay['method'], (string) $share, $index === $plan->feeIndex)
                : $this->paymentQuote->quote($stay['booking'], $stay['method'], (string) $share, $index === $plan->feeIndex);

            if ($quote->isRefused()) {
                return $this->refused((string) $quote->refusal, $stay['lodge']->name);
            }

            $surcharge = $surcharge->plus($quote->surchargeNet?->getAmount() ?? 0);
            $tax = $tax->plus($quote->surchargeTax?->getAmount() ?? 0);
            $total = $total->plus($quote->total?->getAmount() ?? 0);
        }

        $extra = BigDecimal::of($amount)->minus(BigDecimal::sum(BigDecimal::zero(), ...array_column($plan->stays, 'balance')));

        return new TripPaymentQuoteData(
            shares: array_map(fn (array $stay, BigDecimal $share): TripPaymentShareData => new TripPaymentShareData(
                propertyName: $stay['lodge']->name,
                reference: $stay['booking'] instanceof Event ? $stay['booking']->number : $stay['booking']->reference,
                owes: (string) $stay['balance']->toScale(2),
                amount: (string) $share->toScale(2),
            ), $plan->stays, $plan->shares),
            amount: (string) BigDecimal::of($amount)->toScale(2),
            surcharge: (string) $surcharge->toScale(2),
            surchargeTax: (string) $tax->toScale(2),
            total: (string) $total->toScale(2),
            extra: $extra->isPositive() ? (string) $extra->toScale(2) : null,
            extraPropertyName: $extra->isPositive() ? $plan->stays[$plan->lead]['lodge']->name : null,
            error: null,
        );
    }

    private function refused(string $refusal, ?string $lodgeName = null): TripPaymentQuoteData
    {
        return TripPaymentQuoteData::refused($this->tripPaymentRefusals->message($refusal, $lodgeName));
    }
}
