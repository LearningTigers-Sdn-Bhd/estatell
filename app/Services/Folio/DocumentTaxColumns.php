<?php

namespace App\Services\Folio;

/**
 * The headings of a proforma's tax columns. They are named by the code of the tax ("SST", "VAT"), or "tax" when the lines
 * have two or more percentage taxes. With no percentage tax on any line `hasTax` is false, and only Qty, Unit price and
 * Amount print.
 */
final readonly class DocumentTaxColumns
{
    public function __construct(
        public bool $hasTax,
        public ?string $code = null,
    ) {}

    public function totalExcluding(): string
    {
        return $this->hasTax ? __('Total excl. :tax', ['tax' => $this->code ?? __('tax')]) : __('Amount');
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
