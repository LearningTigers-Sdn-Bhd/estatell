<?php

namespace App\Services\Rates;

/**
 * Every guest of a booking on one package plan, over all its rooms and beds: the adults (a bed counts as one) and the
 * child ages. A package priced by pax tier picks its price row from the paying guests of the whole party.
 * See docs/09-packages/02-package-prices.md#pax-tiers.
 */
final class QuoteParty
{
    /**
     * @param  list<int>  $childAges
     */
    public function __construct(
        public readonly int $adults,
        public readonly array $childAges = [],
    ) {}

    /**
     * The party of several lines: each is the adults (or beds) and child ages of one room or bed line.
     *
     * @param  iterable<array{0: int, 1: list<int>}>  $lines
     */
    public static function ofLines(iterable $lines): self
    {
        $adults = 0;
        $childAges = [];

        foreach ($lines as [$lineAdults, $lineChildAges]) {
            $adults += $lineAdults;
            array_push($childAges, ...$lineChildAges);
        }

        return new self($adults, $childAges);
    }
}
