<?php

namespace App\Services\Folio;

/**
 * Where a document row comes from, so the tax columns of a proforma can match a tax or a discount to its charge. `key` names the row and
 * `parentKey` the charge or discount it belongs to. A posted row has the transaction code of its line; a Scheduled tax row has its tax instead.
 * `nightId` is the unit night of a room or inclusion line.
 */
final readonly class DocumentRowSource
{
    public function __construct(
        public string $key,
        public ?string $parentKey = null,
        public ?int $codeId = null,
        public ?int $taxId = null,
        public ?int $nightId = null,
    ) {}
}
