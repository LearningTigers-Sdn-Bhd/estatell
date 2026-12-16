<?php

namespace App\Services\AiAssistant;

use App\Enums\AiRuleTrigger;
use App\Enums\AiTool;

/**
 * The rules an admin previews and tests for one template: the saved draft, or the live version when there is no draft.
 */
final readonly class AiTemplateRuleSet
{
    /**
     * @param  int|null  $liveNumber  The version guests get, or null before the first publish.
     * @param  list<array{trigger: AiRuleTrigger, question: string, name: string, isLocked: bool, text: string, tools: list<AiTool>}>  $rules  In prompt order.
     * @param  list<string>  $leftOut  The names of the rules that cannot be built yet.
     */
    public function __construct(
        public ?int $liveNumber,
        public bool $isDraft,
        public array $rules,
        public array $leftOut,
    ) {}
}
