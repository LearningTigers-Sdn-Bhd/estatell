<?php

namespace App\Services\Folio;

use Brick\Math\BigDecimal;

/**
 * The totals block of a proforma with tax columns: the charges before tax, each tax, the total, what is paid or billed,
 * and the balance (below 0 is a credit). A trip adds up its lodges, so a tax two lodges share is one row.
 */
final readonly class DocumentTotals
{
    /**
     * @param  list<DocumentTaxLine>  $taxes
     */
    public function __construct(
        public string $gross,
        public array $taxes,
        public string $total,
        public string $payment,
        public string $balance,
    ) {}

    /**
     * @param  list<DocumentLineGroups>  $parts
     */
    public static function of(array $parts, string $balance): self
    {
        $gross = $total = BigDecimal::zero();
        $taxes = [];

        foreach ($parts as $lines) {
            $gross = $gross->plus($lines->chargesSubtotal);
            $total = $total->plus($lines->total);

            foreach ($lines->taxes as $tax) {
                $taxes[$tax->label] = ($taxes[$tax->label] ?? BigDecimal::zero())->plus($tax->amount);
            }
        }

        return new self(
            (string) $gross->toScale(2),
            array_map(fn (string|int $label, BigDecimal $amount): DocumentTaxLine => new DocumentTaxLine((string) $label, (string) $amount->toScale(2)), array_keys($taxes), array_values($taxes)),
            (string) $total->toScale(2),
            (string) $total->minus($balance)->toScale(2),
            $balance,
        );
    }
}
