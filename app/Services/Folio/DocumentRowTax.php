<?php

namespace App\Services\Folio;

/**
 * The property tax of a tax row. `rate` is its percentage today, or null for a flat tax, which never prints on a charge line.
 */
final readonly class DocumentRowTax
{
    public function __construct(
        public int $id,
        public string $code,
        public ?string $rate,
    ) {}
}
