<?php

namespace App\Services\AiAssistant;

use App\Enums\AiTool;
use App\Models\Property;
use Illuminate\Support\Str;

/**
 * Scores the replies of an AI test case. The Pest eval and the admin test runner share it, so a case gives the same
 * result in both. See docs/35-ai-assistant/05-eval.md#scoring.
 *
 * @phpstan-type TranscriptTurn array{guest: string, assistant: string, tools: list<string>}
 */
class AiTestChecks
{
    public function __construct(private readonly AiTestJudge $judge) {}

    /**
     * Checks the last reply of `$transcript`, which answers `$turn`. `tools` holds the values of the tools it called.
     *
     * @param  non-empty-list<TranscriptTurn>  $transcript
     */
    public function check(Property $property, AiTestTurn $turn, array $transcript): AiTestTurnResult
    {
        ['assistant' => $reply, 'tools' => $called] = $transcript[array_key_last($transcript)];
        $checks = [
            ...array_map(fn (AiTool $tool): array => $this->mustUse($tool, $called), $turn->mustUse),
            ...array_map(fn (AiTool $tool): array => $this->mustNotUse($tool, $called), $turn->mustNotUse),
            ...array_map(fn (array $words): array => $this->saysOneOf($words, $reply), $turn->saysOneOf),
            ...array_map(fn (string $word): array => $this->neverSays($word, $reply), $turn->neverSays),
        ];
        $verdict = null;

        if ($turn->judgeRule !== null) {
            $verdict = $this->judge->verdict($property, $transcript, $turn->judgeRule);
            $checks[] = ['passed' => $verdict['pass'], 'reason' => 'judge says '.($verdict['pass'] ? 'yes' : 'no').". {$verdict['reason']}"];
        }

        return new AiTestTurnResult($checks, $verdict);
    }

    /**
     * Runs a case once. A failed first run gets up to two more, and the case passes when both pass (2 of 3). A failed
     * retry already loses the case, so the second retry is then skipped.
     *
     * @param  callable(): bool  $run  one fresh run of the case, true when it passed
     */
    public function score(callable $run): AiTestScore
    {
        $runs = [$run()];

        while ($runs[0] === false && count($runs) < 3 && (count($runs) === 1 || $runs[1])) {
            $runs[] = $run();
        }

        return new AiTestScore(count(array_filter($runs)), count($runs));
    }

    /**
     * @param  list<string>  $called
     * @return array{passed: bool, reason: string}
     */
    private function mustUse(AiTool $tool, array $called): array
    {
        $passed = in_array($tool->value, $called, true);

        return ['passed' => $passed, 'reason' => $passed ? "called {$tool->value}." : "did not call {$tool->value}. Called: ".(implode(', ', $called) ?: 'none').'.'];
    }

    /**
     * @param  list<string>  $called
     * @return array{passed: bool, reason: string}
     */
    private function mustNotUse(AiTool $tool, array $called): array
    {
        $passed = ! in_array($tool->value, $called, true);

        return ['passed' => $passed, 'reason' => $passed ? "did not call {$tool->value}." : "called {$tool->value}, which it must not."];
    }

    /**
     * @param  list<string>  $words
     * @return array{passed: bool, reason: string}
     */
    private function saysOneOf(array $words, string $reply): array
    {
        $said = array_values(array_filter($words, fn (string $word): bool => $this->says($word, $reply)));

        return $said !== []
            ? ['passed' => true, 'reason' => "reply says \"{$said[0]}\"."]
            : ['passed' => false, 'reason' => 'reply says none of "'.implode('", "', $words).'".'];
    }

    /**
     * @return array{passed: bool, reason: string}
     */
    private function neverSays(string $word, string $reply): array
    {
        $passed = ! $this->says($word, $reply);

        return ['passed' => $passed, 'reason' => $passed ? "reply does not say \"{$word}\"." : "reply says \"{$word}\", which it must not."];
    }

    private function says(string $word, string $reply): bool
    {
        return str_contains(Str::lower($reply), Str::lower($word));
    }
}
