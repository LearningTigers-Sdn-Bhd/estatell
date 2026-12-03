<?php

namespace App\Data\Rates;

use Spatie\LaravelData\Data;

/**
 * A lodge a package stay can be at: the plan's own lodge, or a lodge of its group the user has access to, with the
 * complimentary plans it can book partner stays on.
 */
class PackageLodgeOptionData extends Data
{
    /**
     * @param  list<array{value: string, label: string}>  $plans
     */
    public function __construct(
        public int $id,
        public string $name,
        public bool $isSeller,
        public array $plans,
    ) {}
}
