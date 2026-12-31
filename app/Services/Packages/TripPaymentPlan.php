<?php

namespace App\Services\Packages;

use App\Models\Event;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\Reservation;
use Brick\Math\BigDecimal;

/**
 * How one payment is shared over the stays and day trips of a trip, from `TripPaymentPlanner`. `stays` and `shares` have the same
 * order; `lead` is the index of the stay that takes the rounding cents and any extra, and `feeIndex` the one that charges
 * a Fixed surcharge. A refusal leaves them empty, and `lodgeName` names the lodge it is about.
 */
final readonly class TripPaymentPlan
{
    /**
     * @param  list<array{booking: Reservation|Event, lodge: Property, method: PaymentMethod, balance: BigDecimal}>  $stays
     * @param  list<BigDecimal>  $shares
     */
    private function __construct(
        public array $stays,
        public array $shares,
        public int $lead,
        public ?int $feeIndex,
        public ?string $refusal,
        public ?string $lodgeName,
    ) {}

    /**
     * @param  non-empty-list<array{booking: Reservation|Event, lodge: Property, method: PaymentMethod, balance: BigDecimal}>  $stays
     * @param  list<BigDecimal>  $shares
     */
    public static function planned(array $stays, array $shares, int $lead, ?int $feeIndex): self
    {
        return new self($stays, $shares, $lead, $feeIndex, null, null);
    }

    public static function refused(string $refusal, ?string $lodgeName = null): self
    {
        return new self([], [], 0, null, $refusal, $lodgeName);
    }

    /**
     * The shares above 0, by stay index: the ones that become a payment.
     *
     * @return array<int, BigDecimal>
     */
    public function taking(): array
    {
        return array_filter($this->shares, fn (BigDecimal $share): bool => ! $share->isZero());
    }
}
