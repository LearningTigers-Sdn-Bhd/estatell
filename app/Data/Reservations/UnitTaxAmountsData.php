<?php

namespace App\Data\Reservations;

use App\Services\Folio\UnitStayAmounts;
use Spatie\LaravelData\Data;

/**
 * The headings and the total of the two amount columns of the night table: without and with percentage taxes. The amounts
 * of each night are on `ReservationNightData`. `including` is null when the tax cannot be worked out.
 */
class UnitTaxAmountsData extends Data
{
    public function __construct(
        public string $excludingLabel,
        public string $includingLabel,
        public string $excluding,
        public ?string $including,
    ) {}

    /**
     * Null when no percentage tax applies to the unit: the table then keeps its one Amount column.
     */
    public static function fromAmounts(?UnitStayAmounts $amounts): ?self
    {
        return $amounts === null || ! $amounts->columns->hasTax ? null : new self(
            $amounts->columns->excluding(),
            $amounts->columns->including(),
            $amounts->total->excluding,
            $amounts->total->including,
        );
    }
}
