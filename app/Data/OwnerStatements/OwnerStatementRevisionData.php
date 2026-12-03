<?php

namespace App\Data\OwnerStatements;

use App\Enums\OwnerStatementStatus;
use Spatie\LaravelData\Data;

class OwnerStatementRevisionData extends Data
{
    public function __construct(
        public int $revision,
        public OwnerStatementStatus $status,
        public string $issuedAt,
        public ?string $issuedBy,
    ) {}
}
