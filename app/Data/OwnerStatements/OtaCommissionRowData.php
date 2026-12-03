<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class OtaCommissionRowData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $percent,
    ) {}
}
