<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves the canvas as the template's draft: replaces the draft's rules, blocks and arrows in one transaction and keeps
 * each rule's key. With no draft yet, the first save makes it. The live version is never touched. Returns null, writing
 * nothing, when the draft changed since the admin opened it (`$draftUpdatedAt` no longer matches). Each rule is made by
 * `CreateAiRule`. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 *
 * @phpstan-import-type SavedRuleInput from \App\Services\AiAssistant\AiRuleInput
 */
class SaveAiTemplateDraft
{
    public function __construct(private readonly CreateAiRule $createRule) {}

    /**
     * @param  list<SavedRuleInput>  $rules
     */
    public function __invoke(User $admin, AiTemplate $template, ?string $draftUpdatedAt, array $rules): ?AiRuleVersion
    {
        return DB::transaction(function () use ($admin, $template, $draftUpdatedAt, $rules): ?AiRuleVersion {
            AiTemplate::query()->lockForUpdate()->findOrFail($template->id);

            $draft = $template->versions()->draft()->first();

            if ($draft?->updated_at?->toIso8601String() !== $draftUpdatedAt) {
                return null;
            }

            if ($draft === null) {
                $draft = AiRuleVersion::query()->create(['ai_template_id' => $template->id]);
            } else {
                AiRule::query()->where('ai_rule_version_id', $draft->id)->delete();
            }

            foreach ($rules as $index => $rule) {
                ($this->createRule)($draft, $rule, $index + 1);
            }

            $draft->touch();

            activity()
                ->performedOn($template)
                ->causedBy($admin)
                ->event('ai-template.draft-saved')
                ->withProperties(['version_id' => $draft->id, 'rules' => count($rules)])
                ->log('AI template draft saved');

            return $draft;
        });
    }
}
