<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * One play of a test case, of up to 3 in its result.
 */
class AiTestChatRunData extends Data
{
    /**
     * @param  bool|null  $passed  Null when the AI did not answer.
     * @param  list<AiTestChatLineData>  $lines
     */
    public function __construct(
        public int $number,
        public ?bool $passed,
        public array $lines,
    ) {}
}
