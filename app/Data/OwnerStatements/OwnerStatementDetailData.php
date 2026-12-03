<?php

namespace App\Data\OwnerStatements;

use App\Enums\OwnerRevenueBase;
use App\Enums\OwnerStatementRowStatus;
use App\Enums\UnitOwnerKind;
use Spatie\LaravelData\Data;

class OwnerStatementDetailData extends Data
{
    /**
     * @param  array{id: int, name: string, kind: UnitOwnerKind}  $owner
     * @param  list<OwnerStatementLineData>  $lines
     * @param  array{revenue: string, costs: string, net: string, ownerAmount: string}  $totals
     * @param  list<OwnerStatementRevisionData>  $revisions
     * @param  array{revenue: string, costs: string, ownerAmount: string}|null  $differences
     */
    public function __construct(
        public array $owner,
        public string $month,
        public OwnerStatementRowStatus $status,
        public OwnerRevenueBase $revenueBase,
        public array $lines,
        public array $totals,
        public string $operatorAmount,
        public array $revisions,
        public bool $isDraft,
        public bool $outOfDate,
        public ?array $differences,
    ) {}
}
