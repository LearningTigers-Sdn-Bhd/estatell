<?php

namespace App\Services\Packages;

use App\Actions\Packages\TripRefundResult;
use App\Actions\Payments\PaymentResult;
use App\Enums\PermissionEnum;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;

/**
 * Plans the refund of one whole trip payment: what each share can still give back, its part and the method it goes back
 * to. `RefundTripPayment` records the plan and the refund form shows it, so the two never disagree. It writes nothing.
 * See docs/09-packages/04-cross-property-packages.md#refund-or-void-a-trip-payment.
 */
class TripRefundPlanner
{
    public function __construct(
        private TripReceipt $tripReceipt,
        private TripShareSplit $tripShareSplit,
        private TripLodges $tripLodges,
        private TripLodgeMethod $tripLodgeMethod,
    ) {}

    /**
     * Shares the amount by what is left of each share. `$methodId` is a method of this lodge; every other lodge uses its own
     * one like it. Refuses an amount that is not above 0 (`amount_invalid`) or above what is left (`refund_exceeds_payment`),
     * a lodge where the actor may not refund, or not to another method (`trip_refund_access_denied`), and a lodge with no
     * matching method (`trip_method_missing`).
     */
    public function plan(User $actor, Property $property, Payment $payment, string $amount, ?int $methodId): TripRefundPlan
    {
        if (preg_match('/^\d{1,8}(\.\d{1,2})?$/', $amount) !== 1 || BigDecimal::of($amount)->isZero()) {
            return TripRefundPlan::refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
        }

        $shares = $this->shares($payment);
        $left = array_values($shares->map(fn (Payment $share): BigDecimal => $this->left($share))->all());

        if ($left === [] || BigDecimal::of($amount)->isGreaterThan(BigDecimal::sum(BigDecimal::zero(), ...$left))) {
            return TripRefundPlan::refused(PaymentResult::REFUSAL_REFUND_EXCEEDS_PAYMENT);
        }

        $picked = null;

        if ($methodId !== null && $methodId !== $payment->payment_method_id) {
            $picked = PaymentMethod::query()->where('property_id', $property->id)->find($methodId);

            if ($picked === null) {
                return TripRefundPlan::refused(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
            }
        }

        $lead = $payment->trip?->lead_reservation_id;
        $main = (int) $shares->search(fn (Payment $share): bool => $share->folio->reservation_id === $lead);
        $amounts = $this->tripShareSplit->capped(BigDecimal::of($amount), $left, $main);
        $planned = [];

        foreach ($shares->values() as $index => $share) {
            $lodge = $share->property_id === $property->id ? $property : $share->folio->property;
            $method = null;

            if (! $amounts[$index]->isZero()) {
                if (! $this->mayRefundAt($actor, $property, $lodge, $picked !== null)) {
                    return TripRefundPlan::refused(TripRefundResult::REFUSAL_ACCESS_DENIED, $lodge->name);
                }

                $method = $picked === null ? null : $this->tripLodgeMethod->at($lodge, $picked);

                if ($picked !== null && $method === null) {
                    return TripRefundPlan::refused(TripRefundResult::REFUSAL_METHOD_MISSING, $lodge->name);
                }
            }

            $planned[] = ['payment' => $share, 'lodge' => $lodge, 'left' => $left[$index], 'amount' => $amounts[$index], 'method' => $method];
        }

        return TripRefundPlan::planned($planned);
    }

    /**
     * Every share of the payment with its lodge, stay or day trip and refunds, in the order `PayTrip` recorded them.
     *
     * @return Collection<int, Payment>
     */
    public function shares(Payment $payment): Collection
    {
        return $this->tripReceipt->shares($payment)
            ->load(['folio.property', 'folio.reservation', 'folio.event'])
            ->loadSum('refunds', 'amount');
    }

    /**
     * What a share from `shares()` can still give back.
     */
    public function left(Payment $share): BigDecimal
    {
        return BigDecimal::of($share->amount)->minus((string) ($share->getAttribute('refunds_sum_amount') ?? '0'))->toScale(2);
    }

    public function mayRefundAt(User $actor, Property $property, Property $lodge, bool $toOtherMethod = false): bool
    {
        return $this->tripLodges->allows($actor, $property, $lodge, PermissionEnum::PaymentRefund)
            && (! $toOtherMethod || $this->tripLodges->allows($actor, $property, $lodge, PermissionEnum::PaymentRefundOtherMethod));
    }
}
