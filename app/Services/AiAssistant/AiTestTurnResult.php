<?php

namespace App\Services\AiAssistant;

/**
 * What the checks say about one reply of an AI test case. `verdict` is the judge's answer, null when the message has no
 * "A good reply…" rule.
 */
final readonly class AiTestTurnResult
{
    /**
     * @param  list<array{passed: bool, reason: string}>  $checks
     * @param  array{pass: bool, reason: string, micros: int}|null  $verdict
     */
    public function __construct(public array $checks, public ?array $verdict) {}

    public function passed(): bool
    {
        return $this->failures() === [];
    }

    /**
     * @return list<string>
     */
    public function failures(): array
    {
        return array_values(array_map(
            fn (array $check): string => $check['reason'],
            array_filter($this->checks, fn (array $check): bool => ! $check['passed']),
        ));
    }
}
