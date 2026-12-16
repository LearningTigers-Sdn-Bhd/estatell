<?php

namespace App\Services\AiAssistant;

/**
 * How many runs of one AI test case passed. A case passes when at least 2 of 3 runs pass.
 */
final readonly class AiTestScore
{
    public function __construct(public int $runsPassed, public int $runsTotal) {}

    public function passed(): bool
    {
        return $this->runsTotal > 0 && $this->runsPassed * 3 >= $this->runsTotal * 2;
    }
}
