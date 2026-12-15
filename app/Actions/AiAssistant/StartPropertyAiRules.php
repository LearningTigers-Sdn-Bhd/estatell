<?php

namespace App\Actions\AiAssistant;

use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Services\AiAssistant\PropertyAiRuleLines;
use Illuminate\Support\Facades\DB;

/**
 * Puts a property with no AI rules on the Default template: a published v1 that copies Default's editable rules (its
 * locked rules stay Linked), then builds the lines. Returns false, writing nothing, when the property already has
 * rules or there is no published Default. See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 */
class StartPropertyAiRules
{
    public function __construct(
        private readonly PropertyAiRuleLines $ruleLines,
        private readonly BuildPropertyAiRules $buildRules,
    ) {}

    public function __invoke(Property $property): bool
    {
        if (AiRuleVersion::query()->where('property_id', $property->id)->exists()) {
            return false;
        }

        $default = $this->ruleLines->defaultVersion();

        if ($default === null) {
            return false;
        }

        $default->load(['rules.blocks.needs', 'rules.connections']);

        DB::transaction(function () use ($property, $default): void {
            $version = AiRuleVersion::query()->create([
                'property_id' => $property->id,
                'number' => 1,
                'based_on_version_id' => $default->id,
                'published_at' => now(),
            ]);

            foreach ($default->rules as $rule) {
                if (! $rule->is_locked) {
                    $this->copyRule($rule, $version);
                }
            }
        });

        ($this->buildRules)($property);

        return true;
    }

    /**
     * Copies a rule, with its blocks, needs and arrows, into another version under the same key.
     */
    private function copyRule(AiRule $rule, AiRuleVersion $version): void
    {
        $copy = $version->rules()->create([
            'key' => $rule->key,
            'position' => $rule->position,
            'is_locked' => false,
        ]);

        /** @var array<int, int> $blockIds */
        $blockIds = [];

        foreach ($rule->blocks as $block) {
            $blockCopy = $copy->blocks()->create($block->only(['kind', 'name', 'wording', 'tool', 'x', 'y']));
            $blockCopy->needs()->createMany($block->needs->map->only(['position', 'wording'])->all());
            $blockIds[$block->id] = $blockCopy->id;
        }

        foreach ($rule->connections as $connection) {
            $copy->connections()->create([
                'from_block_id' => $blockIds[$connection->from_block_id],
                'exit' => $connection->exit,
                'to_block_id' => $blockIds[$connection->to_block_id],
            ]);
        }
    }
}
