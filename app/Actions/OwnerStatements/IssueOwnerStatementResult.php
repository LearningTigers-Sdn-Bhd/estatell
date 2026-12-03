<?php

namespace App\Actions\OwnerStatements;

use App\Models\OwnerStatement;

final readonly class IssueOwnerStatementResult
{
    public function __construct(
        public ?OwnerStatement $statement = null,
        public ?string $refusal = null,
    ) {}
}
