<?php

namespace App\Services\AiAssistant;

use App\Enums\AiTestCheckKind;
use App\Enums\AiTool;
use App\Models\AiTestCase;
use App\Models\AiTestCaseCheck;
use App\Models\AiTestCaseTurn;
use App\Models\AiTestCheckWord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Turns a saved AI test case into the guest messages and checks to play, with its date tokens written out for `$today`.
 */
class AiTestCaseTurns
{
    public function __construct(private readonly AiTestDates $dates) {}

    /**
     * @return list<AiTestTurn>
     */
    public function forCase(AiTestCase $case, CarbonImmutable $today): array
    {
        $case->loadMissing('turns.checks.words');

        return array_values($case->turns->map(fn (AiTestCaseTurn $turn): AiTestTurn => new AiTestTurn(
            message: $this->dates->expand($turn->message, $today),
            mustUse: $this->tools($turn, AiTestCheckKind::MustUseTool),
            mustNotUse: $this->tools($turn, AiTestCheckKind::MustNotUseTool),
            saysOneOf: $this->words($turn, AiTestCheckKind::SaysOneOf, $today),
            neverSays: array_merge(...$this->words($turn, AiTestCheckKind::NeverSays, $today)),
            judgeRule: blank($turn->judge_rule) ? null : $this->dates->expand($turn->judge_rule, $today),
        ))->all());
    }

    /**
     * @return list<AiTool>
     */
    private function tools(AiTestCaseTurn $turn, AiTestCheckKind $kind): array
    {
        return array_values($this->checks($turn, $kind)->map(fn (AiTestCaseCheck $check): ?AiTool => $check->tool)->filter()->all());
    }

    /**
     * The words of each check of this kind.
     *
     * @return list<list<string>>
     */
    private function words(AiTestCaseTurn $turn, AiTestCheckKind $kind, CarbonImmutable $today): array
    {
        return array_values($this->checks($turn, $kind)
            ->map(fn (AiTestCaseCheck $check): array => array_values($check->words->map(fn (AiTestCheckWord $word): string => $this->dates->expand($word->word, $today))->all()))
            ->all());
    }

    /**
     * @return Collection<int, AiTestCaseCheck>
     */
    private function checks(AiTestCaseTurn $turn, AiTestCheckKind $kind): Collection
    {
        return $turn->checks->filter(fn (AiTestCaseCheck $check): bool => $check->kind === $kind)->toBase();
    }
}
