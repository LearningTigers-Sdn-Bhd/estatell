<?php

namespace App\Actions\Packages;

use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\RefundPayment;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Services\Packages\TripPostingKeys;
use App\Services\Packages\TripReceipt;
use App\Services\Packages\TripRefundPlanner;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RefundTripPayment
{
    public function __construct(
        private RefundPayment $refundPayment,
        private TripRefundPlanner $tripRefundPlanner,
        private TripReceipt $tripReceipt,
        private TripPostingKeys $tripPostingKeys,
    ) {}

    /**
     * Give money back from a whole trip payment, in one transaction: `TripRefundPlanner` shares the amount by what is left
     * of each share, and `RefundPayment` records each part on the share's own folio, at its own lodge. `$payment` is any
     * share. `$methodId` is another method of this lodge, with a reason; every other lodge uses its own one like it.
     *
     * The key of each part is derived from the form's key, so a repeat refunds nothing twice and returns the first
     * refunds. The folios are locked before what is left is read, in the order `PayTrip` recorded the shares.
     *
     * Refuses, writing nothing at any lodge: any refusal of the plan, and any refusal of `RefundPayment`, such as a closed
     * folio. Logs `trip.refunded` on the trip's lead with each part, besides each lodge's own `payment.refunded`.
     * See docs/09-packages/04-cross-property-packages.md#refund-or-void-a-trip-payment.
     */
    public function __invoke(User $actor, Property $property, Payment $payment, string $amount, ?string $reference, string $idempotencyKey, ?int $methodId = null, ?string $reason = null, ?string $notes = null): TripRefundResult
    {
        return $this->run($actor, $property, $payment, $amount, $reference, $idempotencyKey, $methodId, $reason, $notes, false);
    }

    /**
     * Fix a whole trip payment recorded by mistake: void every share, to its own method. Every share must be posted on its
     * lodge's current business date and have no refund yet. Logs `trip.payment_voided` on the trip's lead.
     */
    public function void(User $actor, Property $property, Payment $payment, string $idempotencyKey, ?string $notes = null): TripRefundResult
    {
        $amount = BigDecimal::sum(BigDecimal::zero(), ...array_values($this->tripReceipt->shares($payment)->map(fn (Payment $share): string => $share->amount)->all()));

        return $this->run($actor, $property, $payment, (string) $amount->toScale(2), null, $idempotencyKey, null, null, $notes, true);
    }

    private function run(User $actor, Property $property, Payment $payment, string $amount, ?string $reference, string $idempotencyKey, ?int $methodId, ?string $reason, ?string $notes, bool $void): TripRefundResult
    {
        $trip = $payment->trip ?? throw new InvalidArgumentException('Only a share of a trip payment is refunded across the trip.');

        try {
            $refunds = DB::transaction(function () use ($actor, $property, $payment, $trip, $amount, $reference, $idempotencyKey, $methodId, $reason, $notes, $void): array {
                $shares = $this->tripReceipt->shares($payment);

                foreach ($shares as $share) {
                    Folio::query()->lockForUpdate()->findOrFail($share->folio_id);
                }

                $recorded = $this->recorded(array_values($shares->flatMap(fn (Payment $share): array => $this->tripPostingKeys->refunds($idempotencyKey, $share))->unique()->all()));

                if ($recorded !== []) {
                    return $recorded;
                }

                if ($void) {
                    $this->refuseRefunded($payment);
                }

                $plan = $this->tripRefundPlanner->plan($actor, $property, $payment, $amount, $methodId);

                if ($plan->refusal !== null) {
                    throw new TripPaymentRefused($plan->refusal, $plan->lodgeName);
                }

                $refunds = [];
                $logged = [];

                foreach ($plan->shares as $part) {
                    if ($part['amount']->isZero()) {
                        continue;
                    }

                    $result = ($this->refundPayment)($actor, $part['payment'], (string) $part['amount']->toScale(2), $reference, $this->tripPostingKeys->refundPart($idempotencyKey, $part['payment']), methodId: $part['method']?->id, reason: $reason, void: $void, notes: $notes);

                    if ($result->isRefused() || $result->payment === null) {
                        throw new TripPaymentRefused((string) ($result->refusal ?? PaymentResult::REFUSAL_PAYMENT_NOT_FOUND), $part['lodge']->name);
                    }

                    $refunds[] = $result->payment;
                    $logged[] = ['payment_id' => $part['payment']->id, 'refund_id' => $result->payment->id, 'amount' => $result->payment->amount];
                }

                activity()
                    ->performedOn($trip->leadReservation)
                    ->causedBy($actor)
                    ->event($void ? 'trip.payment_voided' : 'trip.refunded')
                    ->withProperties([
                        'amount' => (string) BigDecimal::of($amount)->toScale(2),
                        'receipt_number' => $payment->receipt_number,
                        'shares' => $logged,
                    ])
                    ->log($void ? 'Trip payment voided' : 'Trip payment refunded');

                return $refunds;
            });
        } catch (TripPaymentRefused $refused) {
            return TripRefundResult::refused($refused->refusal, $refused->lodgeName);
        }

        return TripRefundResult::refunded($refunds);
    }

    /**
     * The refunds an earlier request with the same form key recorded, in order: every part, or the one refund of a form first
     * sent for one stay.
     *
     * @param  list<string>  $keys  From `TripPostingKeys::refunds()`, for every share
     * @return list<Payment>
     */
    private function recorded(array $keys): array
    {
        return array_values(Payment::query()
            ->whereIn('folio_line_id', FolioLine::query()->whereIn('idempotency_key', $keys)->select('id'))
            ->orderBy('id')
            ->get()
            ->all());
    }

    /**
     * A void takes the whole payment back, so no share may have a refund.
     *
     * @throws TripPaymentRefused
     */
    private function refuseRefunded(Payment $payment): void
    {
        foreach ($this->tripRefundPlanner->shares($payment) as $share) {
            if (! $this->tripRefundPlanner->left($share)->isEqualTo($share->amount)) {
                throw new TripPaymentRefused(PaymentResult::REFUSAL_VOID_HAS_REFUND, $share->folio->property->name);
            }
        }
    }
}
