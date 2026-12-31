<?php

namespace App\Services\Folio;

use Brick\Math\BigDecimal;

/**
 * The totals block of a proforma: the charges before tax, each tax, the rounding when there is one, the total, what is paid or billed,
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
        public ?string $rounding = null,
    ) {}

    /**
     * @param  list<DocumentLineGroups>  $parts
     * @param  list<DocumentLineGroups>  $unlisted  The parts of a trip that print no charges, whose rounding still counts.
     */
    public static function of(array $parts, string $balance, array $unlisted = []): self
    {
        $gross = $total = $rounding = BigDecimal::zero();
        $taxes = [];

        foreach ($parts as $lines) {
            $gross = $gross->plus($lines->chargesSubtotal);
            $total = $total->plus($lines->total);
            $rounding = $rounding->plus($lines->rounding ?? '0');

            foreach ($lines->taxes as $tax) {
                $taxes[$tax->label] = ($taxes[$tax->label] ?? BigDecimal::zero())->plus($tax->amount);
            }
        }

        foreach ($unlisted as $lines) {
            $total = $total->plus($lines->rounding ?? '0');
            $rounding = $rounding->plus($lines->rounding ?? '0');
        }

        return new self(
            (string) $gross->toScale(2),
            array_map(fn (string|int $label, BigDecimal $amount): DocumentTaxLine => new DocumentTaxLine((string) $label, (string) $amount->toScale(2)), array_keys($taxes), array_values($taxes)),
            (string) $total->toScale(2),
            (string) $total->minus($balance)->toScale(2),
            $balance,
            $rounding->isZero() ? null : (string) $rounding->toScale(2),
        );
    }
}
