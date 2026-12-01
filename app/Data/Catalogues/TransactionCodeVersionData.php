<?php

namespace App\Data\Catalogues;

use App\Models\TransactionCode;
use App\Models\TransactionCodeVersion;
use Spatie\LaravelData\Data;

/**
 * One row of a code's history: the code and name it had from `effectiveFrom` (a business date) on, and who changed it.
 * `changedBy` is null for the original code.
 */
class TransactionCodeVersionData extends Data
{
    public function __construct(
        public string $effectiveFrom,
        public string $code,
        public string $name,
        public ?string $changedBy,
    ) {}

    /**
     * The history of a code, newest first. Empty when `versions.changedBy` is not loaded or the code never changed.
     *
     * @return list<self>
     */
    public static function historyOf(TransactionCode $transactionCode): array
    {
        if (! $transactionCode->relationLoaded('versions')) {
            return [];
        }

        return array_values($transactionCode->versions
            ->sortByDesc(fn (TransactionCodeVersion $version): string => $version->effective_from->toDateString())
            ->map(fn (TransactionCodeVersion $version): self => new self(
                effectiveFrom: $version->effective_from->toDateString(),
                code: $version->code,
                name: $version->name,
                changedBy: $version->changedBy?->name,
            ))
            ->all());
    }
}
