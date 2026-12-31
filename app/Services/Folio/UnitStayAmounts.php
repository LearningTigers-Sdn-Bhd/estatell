<?php

namespace App\Services\Folio;

/**
 * The amounts of one unit without and with percentage taxes: each night by its id, and the total. A day use unit has no
 * nights, only its total. `columns` says whether any percentage tax applies, and its code.
 */
final readonly class UnitStayAmounts
{
    /**
     * @param  array<int, StayAmount>  $nights  By unit night id.
     */
    public function __construct(
        public array $nights,
        public StayAmount $total,
        public DocumentAmountColumns $columns,
    ) {}
}
