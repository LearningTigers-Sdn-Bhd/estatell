<?php

namespace App\Services\AiAssistant;

use App\Enums\AiTestLineKind;

/**
 * One play of an AI test case, as `PlayAiTestCase` saw it before it rolled everything back.
 */
final readonly class AiTestAttempt
{
    /**
     * @param  bool|null  $passed  Null when the AI did not answer, which is not the rules' fault.
     * @param  list<array{kind: AiTestLineKind, text: string, passed: bool|null}>  $lines  The chat with its checks, in order.
     * @param  string|null  $reason  The first check that failed.
     * @param  int  $micros  What the replies and the judge cost, in millionths of a US dollar.
     */
    public function __construct(
        public ?bool $passed,
        public array $lines,
        public ?string $reason,
        public int $micros,
    ) {}
}
