<?php

namespace App\Data\ExtraBeds;

use Spatie\LaravelData\Data;

/** One type on the Extra beds page: how many are free on each night shown. */
class ExtraBedStockRowData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public int $quantity,
        public bool $active,
        /** @var list<int> Free beds, one per night shown. */
        public array $free,
    ) {}
}
