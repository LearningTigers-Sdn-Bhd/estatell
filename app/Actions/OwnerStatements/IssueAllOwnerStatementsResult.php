<?php

namespace App\Actions\OwnerStatements;

final readonly class IssueAllOwnerStatementsResult
{
    /** @param array<int, array{ownerName: string, message: string}> $refusals */
    public function __construct(
        public int $issued = 0,
        public int $skipped = 0,
        public array $refusals = [],
        public ?string $refusal = null,
    ) {}
}
