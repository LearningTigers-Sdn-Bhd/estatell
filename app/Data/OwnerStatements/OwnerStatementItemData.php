<?php

namespace App\Data\OwnerStatements;

use App\Models\OwnerStatement;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/** @phpstan-import-type Snapshot from OwnerStatementData */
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
        public ?OwnerPaymentData $payment,
    ) {}

    public static function fromModel(OwnerStatement $statement, ?OwnerPaymentData $payment = null): self
    {
        /** @var Snapshot $snapshot */
        $snapshot = $statement->snapshot;
        $month = CarbonImmutable::parse($snapshot['month']);

        return new self(
            month: $month->format('Y-m'),
            label: $month->translatedFormat('F Y'),
            ownerAmount: $snapshot['totals']['owner_amount'],
            units: array_values(array_unique(array_column($snapshot['lines'], 'room_number'))),
            issuedAt: $statement->issued_at->toIso8601String(),
            revised: $statement->revision > 1,
            payment: $payment,
        );
    }
}
