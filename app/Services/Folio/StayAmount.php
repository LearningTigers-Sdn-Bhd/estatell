<?php

namespace App\Services\Folio;

/**
 * What a night or a day use block costs without and with its percentage taxes. A flat tax is in neither. `including` is
 * null when the tax cannot be worked out, and `excluding` is then the stored price.
 */
final readonly class StayAmount
{
    public function __construct(
        public string $excluding,
        public ?string $including,
    ) {}
}
