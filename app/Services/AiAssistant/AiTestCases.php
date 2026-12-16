<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiTestCaseData;
use App\Data\AiAssistant\AiTestCasePageData;
use App\Data\AiAssistant\AiTestCaseRowData;
use App\Data\AiAssistant\AiTestCaseTurnData;
use App\Data\AiAssistant\AiTestPlaceData;
use App\Data\AiAssistant\AiTestResultData;
use App\Enums\AiPlace;
use App\Enums\AiTool;
use App\Models\AiTemplate;
use App\Models\AiTestCase;
use App\Models\AiTestRun;
use App\Models\AiThread;

/**
 * Reads the test cases of an AI template: the list, and the case page for a saved case, an empty one or a test chat.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#case-page.
 */
class AiTestCases
{
    public function __construct(
        private readonly AiThreads $threads,
        private readonly AiTestRuns $runs,
        private readonly AiTemplateRules $rules,
    ) {}

    /**
     * @return list<AiTestCaseRowData>
     */
    public function rows(AiTemplate $template): array
    {
        $tested = $this->rules->testedVersion($template);

        return array_values($template->testCases()->with('result.run')->get()->map(fn (AiTestCase $case): AiTestCaseRowData => AiTestCaseRowData::fromModel($case, $this->runs->resultOf($case, $tested)))->all());
    }

    public function editPage(AiTemplate $template, AiTestCase $case): AiTestCasePageData
    {
        return $this->page($template, AiTestCaseData::fromModel($case->load(['turns.checks.words', 'result.run'])), result: $this->runs->resultOf($case, $this->rules->testedVersion($template)));
    }

    /**
     * The page for a new case. With a test chat, its guest messages and the tools the AI used are filled in.
     */
    public function createPage(AiTemplate $template, ?AiThread $chat = null): AiTestCasePageData
    {
        return $this->page($template, AiTestCaseData::unsaved(
            $chat === null ? AiPlace::ConciergeLobby : $chat->place,
            $chat === null ? [] : $this->turnsOf($chat),
        ), $chat !== null);
    }

    private function page(AiTemplate $template, AiTestCaseData $case, bool $fromChat = false, ?AiTestResultData $result = null): AiTestCasePageData
    {
        return new AiTestCasePageData(
            templateId: $template->id,
            templateName: $template->name,
            case: $case,
            fromChat: $fromChat,
            groups: array_values($template->testCases()->reorder('group_name')->distinct()->pluck('group_name')->all()),
            places: array_map(AiTestPlaceData::fromEnum(...), AiPlace::templatePlaces()),
            hasKey: filled(config('ai.eval_key')),
            isRunning: AiTestRun::query()->ofTemplate($template)->active()->exists(),
            result: $result,
        );
    }

    /**
     * The guest messages that got a reply, oldest first, each with the tools of that reply. A message the AI could not
     * answer is left out.
     *
     * @return list<AiTestCaseTurnData>
     */
    private function turnsOf(AiThread $chat): array
    {
        $turns = [];
        $guest = null;

        foreach ($this->threads->uiMessages($chat) as $message) {
            if ($message['role'] === 'user') {
                $guest = $this->text($message['parts']);

                continue;
            }

            if ($guest !== null) {
                $turns[] = AiTestCaseTurnData::fromChat($guest, $this->tools($message['parts']));
                $guest = null;
            }
        }

        return $turns;
    }

    /**
     * @param  list<array<string, mixed>>  $parts
     */
    private function text(array $parts): string
    {
        return implode('', array_map(fn (array $part): string => $part['type'] === 'text' ? (string) $part['text'] : '', $parts));
    }

    /**
     * @param  list<array<string, mixed>>  $parts
     * @return list<AiTool>
     */
    private function tools(array $parts): array
    {
        return array_values(array_filter(array_map(
            fn (array $part): ?AiTool => str_starts_with((string) $part['type'], 'tool-') ? AiTool::tryFrom(substr((string) $part['type'], strlen('tool-'))) : null,
            $parts,
        )));
    }
}
