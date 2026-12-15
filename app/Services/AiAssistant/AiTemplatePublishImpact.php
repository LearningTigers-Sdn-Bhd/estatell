<?php

namespace App\Services\AiAssistant;

use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * What publishing a template's draft reaches: the properties on the template and how many locked rules change for them
 * at once. See docs/35-ai-assistant/08-ai-templates-admin.md#publishing.
 */
class AiTemplatePublishImpact
{
    public function __construct(private readonly AiRuleLineBuilder $lineBuilder) {}

    /**
     * The properties whose newest published version is based on one of the template's versions.
     *
     * @return list<int>
     */
    public function propertyIds(AiTemplate $template): array
    {
        /** @var list<int> $ids */
        $ids = DB::table('ai_rule_versions as property_version')
            ->join('ai_rule_versions as template_version', 'template_version.id', '=', 'property_version.based_on_version_id')
            ->where('template_version.ai_template_id', $template->id)
            ->whereNotNull('property_version.property_id')
            ->whereRaw('property_version.number = (select max(newest.number) from ai_rule_versions as newest where newest.property_id = property_version.property_id)')
            ->distinct()
            ->orderBy('property_version.property_id')
            ->pluck('property_version.property_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return $ids;
    }

    /**
     * The locked rules the draft adds, removes, locks, unlocks or words differently from the live version, matched by
     * key.
     */
    public function lockedChanges(AiRuleVersion $draft, ?AiRuleVersion $live): int
    {
        $draftRules = $this->byKey($draft);
        $liveRules = $live === null ? [] : $this->byKey($live);
        $changes = 0;

        foreach (array_unique([...array_keys($draftRules), ...array_keys($liveRules)]) as $key) {
            $now = $draftRules[$key] ?? null;
            $before = $liveRules[$key] ?? null;

            if (! ($now['locked'] ?? false) && ! ($before['locked'] ?? false)) {
                continue;
            }

            if ($now !== $before) {
                $changes++;
            }
        }

        return $changes;
    }

    /**
     * @return array<string, array{locked: bool, line: string|null}>
     */
    private function byKey(AiRuleVersion $version): array
    {
        $version->loadMissing(['rules.blocks.needs', 'rules.connections']);

        return $version->rules
            ->mapWithKeys(fn (AiRule $rule): array => [$rule->key => ['locked' => $rule->is_locked, 'line' => $this->line($rule)]])
            ->all();
    }

    private function line(AiRule $rule): ?string
    {
        try {
            return $this->lineBuilder->line($rule);
        } catch (LogicException) {
            return null;
        }
    }
}
