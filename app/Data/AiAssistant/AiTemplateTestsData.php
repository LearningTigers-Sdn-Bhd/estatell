<?php

namespace App\Data\AiAssistant;

use App\Enums\AiPlace;
use App\Models\AiTemplate;
use App\Services\AiAssistant\AiTemplateRuleSet;
use Spatie\LaravelData\Data;

/**
 * The Test cases tab of one AI template. See docs/35-ai-assistant/08-ai-templates-admin.md#test-cases-tab.
 */
class AiTemplateTestsData extends Data
{
    /**
     * @param  int|null  $liveNumber  The version guests get, or null before the first publish.
     * @param  bool  $testsDraft  Whether tests use the saved draft rather than the live version.
     * @param  list<string>  $leftOutRules  The names of the rules that cannot be built yet.
     * @param  list<array{value: string, label: string}>  $places
     * @param  bool  $hasKey  Whether the server has Estatell's eval key.
     * @param  list<AiTestCaseRowData>  $cases
     * @param  string  $example  A guest message with dates the test hotel has rooms on.
     * @param  AiTestRunData|null  $run  The last run, or null before the first one.
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?int $liveNumber,
        public bool $testsDraft,
        public array $leftOutRules,
        public array $places,
        public bool $hasKey,
        public string $example,
        public array $cases,
        public ?AiTestRunData $run,
    ) {}

    /**
     * @param  list<AiTestCaseRowData>  $cases
     */
    public static function forTemplate(AiTemplate $template, AiTemplateRuleSet $rules, string $example, array $cases, ?AiTestRunData $run): self
    {
        return new self($template->id, $template->name, $rules->liveNumber, $rules->isDraft, $rules->leftOut, AiPlace::testOptions(), filled(config('ai.eval_key')), $example, $cases, $run);
    }
}
