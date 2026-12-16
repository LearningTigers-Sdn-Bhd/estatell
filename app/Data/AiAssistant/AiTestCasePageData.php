<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * The case page: the case and what its pickers offer. See docs/35-ai-assistant/08-ai-templates-admin.md#case-page.
 */
class AiTestCasePageData extends Data
{
    /**
     * @param  bool  $fromChat  Whether an unsaved case came from a test chat.
     * @param  list<string>  $groups  The group names the template's cases already use.
     * @param  list<AiTestPlaceData>  $places
     * @param  bool  $hasKey  Whether the server has Estatell's eval key.
     * @param  bool  $isRunning  Whether a run of this template is going, also one without this case.
     * @param  AiTestResultData|null  $result  The last result of a saved case.
     */
    public function __construct(
        public int $templateId,
        public string $templateName,
        public AiTestCaseData $case,
        public bool $fromChat,
        public array $groups,
        public array $places,
        public bool $hasKey,
        public bool $isRunning,
        public ?AiTestResultData $result,
    ) {}
}
