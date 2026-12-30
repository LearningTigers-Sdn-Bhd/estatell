<?php

namespace App\Services\Folio;

/**
 * What a customer document prints for its lines: the groups, the tax summary, the charges subtotal (charges and
 * discounts, without tax) and the total. `showRoomColumn` is true when the lines are one list by date and the document
 * has more than one unit. `taxBreakdown` says whether the taxes are per tax or one "Tax" total. `amountColumns` is null
 * on a document that is not a printed proforma. `rounding` is the signed rounding in the total, or null when there is none:
 * it is in neither the groups nor the subtotal. Amounts are decimal strings with two decimals.
 */
final readonly class DocumentLineGroups
{
    /**
     * @param  list<DocumentLineGroup>  $groups
     * @param  list<DocumentTaxLine>  $taxes
     */
    public function __construct(
        public array $groups,
        public array $taxes,
        public string $chargesSubtotal,
        public string $total,
        public bool $taxBreakdown = true,
        public bool $showRoomColumn = false,
        public ?DocumentAmountColumns $amountColumns = null,
        public ?string $rounding = null,
    ) {}
}
