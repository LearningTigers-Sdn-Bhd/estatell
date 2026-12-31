<?php

namespace App\Services\Folio;

use Illuminate\Support\Str;

/**
 * Where a document row comes from, so the tax columns of a proforma can match a tax or a discount to its charge. `key` names the row and
 * `parentKey` the charge or discount it belongs to. A posted row has the transaction code of its line; a Scheduled tax row has its tax instead.
 * `nightId` is the unit night of a room or inclusion line. `chargeKey` is the key a charge posts with: the parts of one price share the text before
 * `:part:`.
 */
final readonly class DocumentRowSource
{
    public function __construct(
        public string $key,
        public ?string $parentKey = null,
        public ?int $codeId = null,
        public ?int $taxId = null,
        public ?int $nightId = null,
        public ?string $chargeKey = null,
    ) {}

    public function isPricePart(): bool
    {
        return str_contains((string) $this->chargeKey, ':part:');
    }

    /** The key of the price this charge belongs to, or null when it is not known. */
    public function priceKey(): ?string
    {
        return $this->chargeKey === null ? null : Str::before($this->chargeKey, ':part:');
    }
}
