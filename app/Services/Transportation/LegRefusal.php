<?php

namespace App\Services\Transportation;

/**
 * A strategy's refusal of a leg: the code (`TransportLegResult::REFUSAL_*`) and, for some, words that name the
 * departure and date.
 */
final readonly class LegRefusal
{
    public function __construct(public string $code, public ?string $detail = null) {}
}
