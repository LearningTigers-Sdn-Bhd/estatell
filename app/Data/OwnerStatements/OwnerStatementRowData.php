<?php

namespace App\Data\OwnerStatements;

use App\Data\Shared\BadgeData;
use App\Enums\OwnerStatementRowStatus;
use App\Enums\UnitOwnerKind;
use Spatie\LaravelData\Data;

class OwnerStatementRowData extends Data
{
    /**
     * @param  list<string>  $units
     */
    public function __construct(
        public int $unitOwnerId,
        public string $ownerName,
        public UnitOwnerKind $kind,
        public array $units,
        public string $revenue,
        public string $costs,
        public string $ownerAmount,
        public string $operatorAmount,
        public OwnerStatementRowStatus $status,
        public ?BadgeData $payment,
        public ?int $revision,
        public ?string $issuedAt,
    ) {}
}
