<?php

namespace App\Services\Folio;

use Carbon\CarbonImmutable;

/**
 * One printed row: a line, or several equal nights merged into one. `nights` is 1 for a single line. A summary row is
 * a whole unit at the Summary detail level: its nights are the unit's room nights, and it has no unit amount. `tax` holds the
 * tax columns of a proforma that prints them.
 */
final readonly class DocumentLineRow
{
    public function __construct(
        public string $description,
        public CarbonImmutable $dateFrom,
        public CarbonImmutable $dateTo,
        public int $nights,
        public string $unitAmount,
        public string $amount,
        public ?string $room = null,
        public bool $summary = false,
        public ?DocumentLineTax $tax = null,
    ) {}

    /**
     * "Room, 3 nights × 1,250.00" for merged nights, "Deluxe King, 3 nights" for a summary row, else the description.
     */
    public function text(): string
    {
        if ($this->summary) {
            return $this->nights === 0 ? $this->description : $this->description.', '.trans_choice(':count night|:count nights', $this->nights);
        }

        if ($this->nights === 1) {
            return $this->description;
        }

        return $this->description.', '.trans_choice(':count night|:count nights', $this->nights).' × '.number_format((float) $this->unitAmount, 2);
    }
}
