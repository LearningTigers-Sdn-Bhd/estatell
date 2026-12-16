<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiPlace;
use App\Enums\AiTestCheckKind;
use App\Models\AiTemplate;
use App\Models\AiTestCase;
use App\Models\AiTestCaseCheck;
use App\Models\AiTestCaseTurn;
use App\Models\AiTestCheckWord;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves a test case with its guest messages and checks. Without `$case` it adds one at the end of the template's list;
 * with one it replaces the messages and checks. Returns null, writing nothing, when the case changed since the admin
 * opened it (`$updatedAt` no longer matches). See docs/35-ai-assistant/08-ai-templates-admin.md#case-page.
 *
 * @phpstan-type TestTurnInput array{message: string, judge_rule: string|null, must_use: list<string>, must_not_use: list<string>, says_one_of: list<list<string>>, never_says: list<string>}
 * @phpstan-type TestCaseInput array{name: string, group_name: string, place: AiPlace, teen_age_group: bool, max_quote_rooms: int|null, turns: list<TestTurnInput>}
 */
class SaveAiTestCase
{
    /**
     * @param  TestCaseInput  $input
     */
    public function __invoke(User $admin, AiTemplate $template, ?AiTestCase $case, ?string $updatedAt, array $input): ?AiTestCase
    {
        return DB::transaction(function () use ($admin, $template, $case, $updatedAt, $input): ?AiTestCase {
            AiTemplate::query()->lockForUpdate()->findOrFail($template->id);
            ['turns' => $turns] = $input;
            unset($input['turns']);

            if ($case === null) {
                $case = $template->testCases()->create([...$input, 'position' => ((int) $template->testCases()->max('position')) + 1]);
            } else {
                $case->refresh();

                if ($case->updated_at?->toIso8601String() !== $updatedAt) {
                    return null;
                }

                $case->update($input);
                $case->touch();
                AiTestCaseTurn::query()->where('ai_test_case_id', $case->id)->delete();
            }

            foreach ($turns as $index => $turn) {
                $this->createTurn($case, $turn, $index + 1);
            }

            activity()
                ->performedOn($case)
                ->causedBy($admin)
                ->event('ai-test-case.saved')
                ->withProperties(['ai_template_id' => $template->id, 'name' => $case->name, 'messages' => count($turns)])
                ->log('AI test case saved');

            return $case;
        });
    }

    /**
     * @param  TestTurnInput  $input
     */
    private function createTurn(AiTestCase $case, array $input, int $position): void
    {
        $turn = AiTestCaseTurn::query()->create(['ai_test_case_id' => $case->id, 'position' => $position, 'message' => $input['message'], 'judge_rule' => $input['judge_rule']]);

        foreach ($input['must_use'] as $tool) {
            $this->createCheck($turn, AiTestCheckKind::MustUseTool, tool: $tool);
        }

        foreach ($input['must_not_use'] as $tool) {
            $this->createCheck($turn, AiTestCheckKind::MustNotUseTool, tool: $tool);
        }

        foreach ($input['says_one_of'] as $words) {
            $this->createCheck($turn, AiTestCheckKind::SaysOneOf, words: $words);
        }

        if ($input['never_says'] !== []) {
            $this->createCheck($turn, AiTestCheckKind::NeverSays, words: $input['never_says']);
        }
    }

    /**
     * @param  list<string>  $words
     */
    private function createCheck(AiTestCaseTurn $turn, AiTestCheckKind $kind, ?string $tool = null, array $words = []): void
    {
        $check = AiTestCaseCheck::query()->create(['ai_test_case_turn_id' => $turn->id, 'kind' => $kind, 'tool' => $tool]);

        foreach ($words as $index => $word) {
            AiTestCheckWord::query()->create(['ai_test_case_check_id' => $check->id, 'position' => $index + 1, 'word' => $word]);
        }
    }
}
