<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;

class MonthOptionData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
        public bool $inProgress,
    ) {}
}
