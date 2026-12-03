<?php

namespace App\Data\OwnerStatements;

use App\Services\OwnerStatements\OwnerStatementFigures;
use App\Services\OwnerStatements\OwnerStatementLineFigures;
use Spatie\LaravelData\Data;

class OwnerForecastMonthData extends Data
{
    public function __construct(
        public string $month,
        public string $label,
        public int $nights,
        public string $revenue,
        public string $costs,
        public string $ownerAmount,
    ) {}

    public static function fromFigures(OwnerStatementFigures $figures): self
    {
        return new self(
            month: $figures->month->format('Y-m'),
            label: $figures->month->translatedFormat('F Y'),
            nights: array_sum(array_map(fn (OwnerStatementLineFigures $line): int => $line->nights, $figures->lines)),
            revenue: $figures->revenue,
            costs: $figures->costs,
            ownerAmount: $figures->ownerAmount,
        );
    }
}
