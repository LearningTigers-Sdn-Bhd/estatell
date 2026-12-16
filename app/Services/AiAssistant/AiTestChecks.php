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
            $checks[] = ['passed' => $verdict['pass'], 'reason' => ($verdict['pass'] ? 'Good reply: ' : 'Not a good reply: ').$verdict['reason']];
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

        return ['passed' => $passed, 'reason' => $passed ? "Used \"{$tool->label()}\"." : "Did not use \"{$tool->label()}\". ".$this->used($called)];
    }

    /**
     * @param  list<string>  $called
     * @return array{passed: bool, reason: string}
     */
    private function mustNotUse(AiTool $tool, array $called): array
    {
        $passed = ! in_array($tool->value, $called, true);

        return ['passed' => $passed, 'reason' => $passed ? "Did not use \"{$tool->label()}\"." : "Used \"{$tool->label()}\", which it must not."];
    }

    /**
     * @param  list<string>  $words
     * @return array{passed: bool, reason: string}
     */
    private function saysOneOf(array $words, string $reply): array
    {
        $said = array_values(array_filter($words, fn (string $word): bool => $this->says($word, $reply)));

        return $said !== []
            ? ['passed' => true, 'reason' => "Says \"{$said[0]}\"."]
            : ['passed' => false, 'reason' => (count($words) === 1 ? 'Does not say "' : 'Says none of "').implode('", "', $words).'".'];
    }

    /**
     * @return array{passed: bool, reason: string}
     */
    private function neverSays(string $word, string $reply): array
    {
        $passed = ! $this->says($word, $reply);

        return ['passed' => $passed, 'reason' => $passed ? "Does not say \"{$word}\"." : "Says \"{$word}\", which it must not."];
    }

    /**
     * @param  list<string>  $called
     */
    private function used(array $called): string
    {
        $labels = array_map(fn (string $tool): string => '"'.(AiTool::tryFrom($tool)?->label() ?? $tool).'"', array_values(array_unique($called)));

        return $labels === [] ? 'It used no tool.' : 'It used '.implode(', ', $labels).'.';
    }

    private function says(string $word, string $reply): bool
    {
        return str_contains(Str::lower($reply), Str::lower($word));
    }
}
