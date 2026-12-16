<?php

namespace App\Services\AiAssistant;

use App\Enums\AiTool;

/**
 * One guest message of an AI test case and the checks on its reply. Each `saysOneOf` entry is one check: the reply must
 * have any of its words, so a reply that must say two things has two entries. `judgeRule` is the "A good reply…" text.
 * Dates are already written out, see `AiTestDates`.
 */
final readonly class AiTestTurn
{
    /**
     * @param  list<AiTool>  $mustUse
     * @param  list<AiTool>  $mustNotUse
     * @param  list<list<string>>  $saysOneOf
     * @param  list<string>  $neverSays
     */
    public function __construct(
        public string $message,
        public array $mustUse = [],
        public array $mustNotUse = [],
        public array $saysOneOf = [],
        public array $neverSays = [],
        public ?string $judgeRule = null,
    ) {}
}
