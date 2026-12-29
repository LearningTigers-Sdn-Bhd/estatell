<?php

namespace App\Services\Folio;

/**
 * The headings of a proforma's amount columns: Qty, Unit price and Total. With tax columns, and a percentage tax on the
 * lines, `hasTax` is true and Total gives way to the total before tax, the rate, the tax and the total with it. They are
 * named by the code of the tax ("SST", "VAT"), or "tax" when the lines have two or more percentage taxes.
 */
final readonly class DocumentAmountColumns
{
    public function __construct(
        public bool $hasTax,
        public ?string $code = null,
    ) {}

    public function totalExcluding(): string
    {
        return $this->hasTax ? __('Total excl. :tax', ['tax' => $this->code ?? __('tax')]) : __('Total');
    }

    public function tax(): string
    {
        return $this->code ?? __('Tax');
    }

    public function totalIncluding(): string
    {
        return __('Total incl. :tax', ['tax' => $this->code ?? __('tax')]);
    }
}
