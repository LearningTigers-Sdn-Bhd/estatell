<?php

namespace App\Services\Packages;

use App\Data\Packages\TripRefundData;
use App\Data\Packages\TripRefundQuoteData;
use App\Data\Packages\TripRefundShareData;
use App\Enums\TripPaymentScope;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * What the refund and void forms show of a whole trip payment: every share with what is left of it, and the parts of a
 * refund before it is recorded. It writes nothing. See
 * docs/09-packages/04-cross-property-packages.md#refund-or-void-a-trip-payment.
 */
class TripPaymentRefunds
{
    public function __construct(
        private TripRefundPlanner $tripRefundPlanner,
        private TripPaymentRefusals $tripPaymentRefusals,
    ) {}

    /**
     * The whole payment behind one share. A refund starts on the whole trip payment, or on this stay for a user who may not
     * refund at every lodge that still holds a part.
     */
    public function of(User $actor, Property $property, Payment $payment): TripRefundData
    {
        $shares = $this->tripRefundPlanner->shares($payment);
        $holding = $shares->filter(fn (Payment $share): bool => $this->tripRefundPlanner->left($share)->isPositive());

        return new TripRefundData(
            amount: $this->sum($shares->map(fn (Payment $share): BigDecimal => BigDecimal::of($share->amount))->all()),
            left: $this->sum($shares->map(fn (Payment $share): BigDecimal => $this->tripRefundPlanner->left($share))->all()),
            startsOn: $holding->every(fn (Payment $share): bool => $this->tripRefundPlanner->mayRefundAt($actor, $property, $share->folio->property))
                ? TripPaymentScope::WholeTrip
                : TripPaymentScope::ThisStay,
            shares: array_values($shares->map(fn (Payment $share): TripRefundShareData => $this->share($share, BigDecimal::of($share->amount)))->all()),
        );
    }

    public function quote(User $actor, Property $property, Payment $payment, string $amount, ?int $methodId): TripRefundQuoteData
    {
        $plan = $this->tripRefundPlanner->plan($actor, $property, $payment, $amount, $methodId);

        if ($plan->refusal !== null) {
            return new TripRefundQuoteData([], null, $this->tripPaymentRefusals->message($plan->refusal, $plan->lodgeName));
        }

        return new TripRefundQuoteData(
            shares: array_map(fn (array $share): TripRefundShareData => $this->share($share['payment'], $share['amount']), $plan->shares),
            total: (string) BigDecimal::of($amount)->toScale(2),
            error: null,
        );
    }

    private function share(Payment $share, BigDecimal $amount): TripRefundShareData
    {
        return new TripRefundShareData(
            propertyName: $share->folio->property->name,
            reference: (string) ($share->folio->reservation->reference ?? $share->folio->event?->number),
            left: (string) $this->tripRefundPlanner->left($share),
            amount: (string) $amount->toScale(2),
        );
    }

    /**
     * @param  array<int, BigDecimal>  $amounts
     */
    private function sum(array $amounts): string
    {
        return (string) BigDecimal::sum(BigDecimal::zero(), ...array_values($amounts))->toScale(2);
    }
}
