<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiTemplateStatus;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Adds a Draft template as a copy of another one's live version, locked rules included, so it starts with the safety
 * rules. The copy is an unpublished draft with the same rule keys. It gets the source's test cases too. Returns null, writing nothing, when the source has no
 * live version. See docs/35-ai-assistant/08-ai-templates-admin.md#the-list.
 */
class CreateAiTemplate
{
    public function __construct(
        private readonly CopyAiRule $copyRule,
        private readonly CopyAiTestCase $copyCase,
    ) {}

    public function __invoke(User $admin, string $name, AiTemplate $source): ?AiTemplate
    {
        $sourceVersion = $source->liveVersion()->with(['rules.blocks.needs', 'rules.connections'])->first();

        if ($sourceVersion === null) {
            return null;
        }

        return DB::transaction(function () use ($admin, $name, $source, $sourceVersion): AiTemplate {
            $template = AiTemplate::query()->create([
                'key' => $this->uniqueKey($name),
                'name' => $name,
                'status' => AiTemplateStatus::Draft,
            ]);

            $draft = AiRuleVersion::query()->create(['ai_template_id' => $template->id]);

            foreach ($sourceVersion->rules as $rule) {
                ($this->copyRule)($rule, $draft, $rule->is_locked);
            }

            foreach ($source->testCases()->with('turns.checks.words')->get() as $case) {
                ($this->copyCase)($case, $template, $case->position);
            }

            activity()
                ->performedOn($template)
                ->causedBy($admin)
                ->event('ai-template.created')
                ->withProperties(['key' => $template->key, 'copied_from' => $source->key, 'copied_version' => $sourceVersion->number])
                ->log('AI template added');

            return $template;
        });
    }

    /**
     * The name as a slug, with -2, -3 and so on when that key is taken.
     */
    private function uniqueKey(string $name): string
    {
        $base = Str::slug($name) ?: 'template';
        $key = $base;
        $suffix = 2;

        while (AiTemplate::query()->where('key', $key)->exists()) {
            $key = $base.'-'.$suffix++;
        }

        return $key;
    }
}
