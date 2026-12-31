<?php

namespace App\Services\Packages;

use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use Brick\Math\BigDecimal;

/**
 * How a refund of one trip payment is shared over its shares, from `TripRefundPlanner`. `left` is what a share can still
 * give back and `amount` its part of the refund. `method` is null when the money goes back to the share's own method. A
 * refusal has no shares, and `lodgeName` names the lodge it is about.
 */
final readonly class TripRefundPlan
{
    /**
     * @param  list<array{payment: Payment, lodge: Property, left: BigDecimal, amount: BigDecimal, method: PaymentMethod|null}>  $shares
     */
    private function __construct(
        public array $shares,
        public ?string $refusal,
        public ?string $lodgeName,
    ) {}

    /**
     * @param  list<array{payment: Payment, lodge: Property, left: BigDecimal, amount: BigDecimal, method: PaymentMethod|null}>  $shares
     */
    public static function planned(array $shares): self
    {
        return new self($shares, null, null);
    }

    public static function refused(string $refusal, ?string $lodgeName = null): self
    {
        return new self([], $refusal, $lodgeName);
    }
}
