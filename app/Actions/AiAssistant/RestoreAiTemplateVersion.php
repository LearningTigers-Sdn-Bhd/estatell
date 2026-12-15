<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Copies a published version's rules, keys and locks into the template's draft, replacing what the draft held. Guests
 * keep the live rules until the next publish. Returns null, writing nothing, for a version that is not published.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#versions.
 */
class RestoreAiTemplateVersion
{
    public function __construct(private readonly CopyAiRule $copyRule) {}

    public function __invoke(User $admin, AiTemplate $template, AiRuleVersion $version): ?AiRuleVersion
    {
        if ($version->ai_template_id !== $template->id || $version->number === null) {
            return null;
        }

        $version->load(['rules.blocks.needs', 'rules.connections']);

        return DB::transaction(function () use ($admin, $template, $version): AiRuleVersion {
            AiTemplate::query()->lockForUpdate()->findOrFail($template->id);

            $draft = $template->versions()->draft()->first();

            if ($draft === null) {
                $draft = AiRuleVersion::query()->create(['ai_template_id' => $template->id]);
            } else {
                AiRule::query()->where('ai_rule_version_id', $draft->id)->delete();
            }

            foreach ($version->rules as $rule) {
                ($this->copyRule)($rule, $draft, $rule->is_locked);
            }

            $draft->touch();

            activity()
                ->performedOn($template)
                ->causedBy($admin)
                ->event('ai-template.restored')
                ->withProperties(['version_id' => $draft->id, 'restored_number' => $version->number])
                ->log('AI template version copied into the draft');

            return $draft;
        });
    }
}
