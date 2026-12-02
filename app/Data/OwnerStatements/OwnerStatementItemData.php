<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class OwnerStatementItemData extends Data
{
    /**
     * @param  list<string>  $units
     */
    public function __construct(
        public string $month,
        public string $label,
        public string $ownerAmount,
        public array $units,
        public string $issuedAt,
        public bool $revised,
    ) {}
}
