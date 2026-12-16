<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * The Flow tab of one AI template: the version on the canvas and its rules. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
class AiTemplateCanvasData extends Data
{
    /**
     * @param  int|null  $liveNumber  The version guests get, or null before the first publish.
     * @param  bool  $showsDraft  Whether the canvas shows the draft rather than the live version.
     * @param  string|null  $draftUpdatedAt  When the draft was last saved, sent back on Save to catch someone else's save.
     * @param  list<AiRuleCanvasData>  $rules
     * @param  int  $propertyCount  The properties on this template, rebuilt on Publish.
     * @param  int  $lockedChanges  The locked rules the saved draft changes, which reach those properties at once.
     * @param  list<string>  $testWarnings  What the publish confirm says about failed test cases and those not run.
     * @param  list<AiToolOptionData>  $tools  The tools a TOOL block may call.
     */
    public function __construct(
        public int $id,
        public string $key,
        public string $name,
        public ?int $liveNumber,
        public bool $showsDraft,
        public ?string $draftUpdatedAt,
        public array $rules,
        public int $propertyCount,
        public int $lockedChanges,
        public array $testWarnings,
        public array $tools,
    ) {}
}
