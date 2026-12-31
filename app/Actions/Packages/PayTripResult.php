<?php

namespace App\Actions\Packages;

use App\Models\Payment;

/**
 * What `PayTrip` returns: one payment per lodge that took a share, all with one receipt number, or a refusal. `lodgeName` names the lodge a refusal
 * is about; a refusal of `RecordPayment` keeps its code in `refusal`.
 */
final readonly class PayTripResult
{
    public const string REFUSAL_NOTHING_DUE = 'trip_nothing_due';

    public const string REFUSAL_NOT_IN_TRIP = 'not_in_trip';

    public const string REFUSAL_METHOD_MISSING = 'trip_method_missing';

    public const string REFUSAL_ACCESS_DENIED = 'trip_payment_access_denied';

    /**
     * @param  list<Payment>  $payments
     */
    private function __construct(
        public array $payments,
        public ?string $refusal,
        public ?string $lodgeName,
    ) {}

    /**
     * @param  list<Payment>  $payments
     */
    public static function paid(array $payments): self
    {
        return new self($payments, null, null);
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
