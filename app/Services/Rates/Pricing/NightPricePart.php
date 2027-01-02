<?php

namespace App\Services\Rates\Pricing;

use App\Models\BookedPricePart;
use App\Models\RatePlanPart;
use Brick\Money\Money;

/**
 * One price part of a quoted night or tour: `amount` of `of` (the price less its inclusions) is charged on the part's
 * item. See docs/09-packages/06-price-parts.md.
 */
final readonly class NightPricePart
{
    public function __construct(
        public RatePlanPart $part,
        public Money $amount,
        public Money $of,
    ) {}

    /**
     * The columns of the `booked_price_parts` row.
     *
     * @return array{rate_plan_part_id: int|null, charge_item_id: int, name: string, amount: string, of_amount: string, position: int}
     */
    public function toColumns(): array
    {
        return [
            'rate_plan_part_id' => $this->part->id,
            'charge_item_id' => $this->part->charge_item_id,
            'name' => $this->part->name,
            'amount' => (string) $this->amount->getAmount(),
            'of_amount' => (string) $this->of->getAmount(),
            'position' => $this->part->position,
        ];
    }

    /**
     * An unsaved row, for a night that is only quoted.
     */
    public function toBooked(): BookedPricePart
    {
        $this->part->loadMissing('chargeItem.transactionCode');

        return (new BookedPricePart($this->toColumns()))->setRelation('chargeItem', $this->part->chargeItem);
    }
}
