<?php

namespace App\Data\OwnerStatements;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

class OwnerBankChangeData extends Data
{
    /**
     * @param  list<array{field: string, from: string|null, to: string|null}>  $changes
     */
    public function __construct(
        public string $at,
        #[LiteralTypeScriptType("'owner' | 'operator'")]
        public string $by,
        public ?string $userName,
        public array $changes,
    ) {}
}
