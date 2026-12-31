<?php

namespace App\Actions\Packages;

use App\Models\Payment;

/**
 * What `RefundTripPayment` returns: one refund per share that gave money back, or a refusal. `lodgeName` names the lodge a
 * refusal is about; a refusal of `RefundPayment` keeps its code in `refusal`.
 */
final readonly class TripRefundResult
{
    public const string REFUSAL_ACCESS_DENIED = 'trip_refund_access_denied';

    public const string REFUSAL_METHOD_MISSING = PayTripResult::REFUSAL_METHOD_MISSING;

    /**
     * @param  list<Payment>  $refunds
     */
    private function __construct(
        public array $refunds,
        public ?string $refusal,
        public ?string $lodgeName,
    ) {}

    /**
     * @param  list<Payment>  $refunds
     */
    public static function refunded(array $refunds): self
    {
        return new self($refunds, null, null);
    }

    public static function refused(string $refusal, ?string $lodgeName = null): self
    {
        return new self([], $refusal, $lodgeName);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
