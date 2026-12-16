<?php

namespace App\Actions\AiAssistant;

use App\Models\AiTemplate;
use App\Models\AiTestCase;
use App\Models\AiTestCaseTurn;

/**
 * Copies a test case with its guest messages and checks into a template, at the given position. Call it inside a
 * transaction, with `turns.checks.words` loaded on the source. `DuplicateAiTestCase` and `CreateAiTemplate` share it.
 */
class CopyAiTestCase
{
    public function __invoke(AiTestCase $source, AiTemplate $template, int $position, ?string $name = null): AiTestCase
    {
        $copy = $template->testCases()->create([
            ...$source->only(['group_name', 'place', 'teen_age_group', 'max_quote_rooms']),
            'name' => $name ?? $source->name,
            'position' => $position,
        ]);

        foreach ($source->turns as $turn) {
            $this->copyTurn($turn, $copy);
        }

        return $copy;
    }

    private function copyTurn(AiTestCaseTurn $source, AiTestCase $case): void
    {
        $turn = $case->turns()->create($source->only(['position', 'message', 'judge_rule']));

        foreach ($source->checks as $check) {
            $copy = $turn->checks()->create($check->only(['kind', 'tool']));

            foreach ($check->words as $word) {
                $copy->words()->create($word->only(['position', 'word']));
            }
        }
    }
}
