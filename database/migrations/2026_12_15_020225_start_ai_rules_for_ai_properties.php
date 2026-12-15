<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Puts every property with the AI assistant on (`ai-assistant`, scope `property:{id}` in Pennant's table) and no AI
 * rules on Default v1: a published v1 that copies Default's editable rules, and the 13 finished lines, which are
 * Default v1's wording word for word. Rows go straight into the tables, so this never changes when the code does.
 * See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 */
return new class extends Migration
{
    public function up(): void
    {
        $defaultVersionId = DB::table('ai_rule_versions')
            ->join('ai_templates', 'ai_templates.id', '=', 'ai_rule_versions.ai_template_id')
            ->where('ai_templates.key', 'default')
            ->where('ai_rule_versions.number', 1)
            ->value('ai_rule_versions.id');

        if ($defaultVersionId === null) {
            return;
        }

        $rules = DB::table('ai_rules')->where('ai_rule_version_id', $defaultVersionId)->orderBy('position')->orderBy('id')->get();
        $blocks = DB::table('ai_rule_blocks')->whereIn('ai_rule_id', $rules->pluck('id'))->orderBy('id')->get()->groupBy('ai_rule_id');
        $connections = DB::table('ai_rule_connections')->whereIn('ai_rule_id', $rules->pluck('id'))->orderBy('id')->get()->groupBy('ai_rule_id');

        $propertyIds = DB::table('features')
            ->where('name', 'ai-assistant')
            ->where('value', 'true')
            ->where('scope', 'like', 'property:%')
            ->pluck('scope')
            ->map(fn (string $scope): int => (int) Str::after($scope, 'property:'))
            ->reject(fn (int $id): bool => DB::table('ai_rule_versions')->where('property_id', $id)->exists())
            ->filter(fn (int $id): bool => DB::table('properties')->where('id', $id)->exists())
            ->values();

        $now = now();

        foreach ($propertyIds as $propertyId) {
            DB::transaction(function () use ($propertyId, $defaultVersionId, $rules, $blocks, $connections, $now): void {
                $versionId = DB::table('ai_rule_versions')->insertGetId([
                    'property_id' => $propertyId,
                    'number' => 1,
                    'based_on_version_id' => $defaultVersionId,
                    'published_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                foreach ($rules as $position => $rule) {
                    $ruleBlocks = $blocks->get($rule->id, collect());

                    if (! $rule->is_locked) {
                        $ruleId = DB::table('ai_rules')->insertGetId([
                            'ai_rule_version_id' => $versionId,
                            'key' => $rule->key,
                            'trigger' => $rule->trigger,
                            'question' => $rule->question,
                            'position' => $rule->position,
                            'is_locked' => false,
                        ]);

                        /** @var array<int, int> $blockIds */
                        $blockIds = [];

                        foreach ($ruleBlocks as $block) {
                            $blockIds[$block->id] = DB::table('ai_rule_blocks')->insertGetId([
                                'ai_rule_id' => $ruleId,
                                'kind' => $block->kind,
                                'name' => $block->name,
                                'wording' => $block->wording,
                                'tool' => $block->tool,
                                'x' => $block->x,
                                'y' => $block->y,
                            ]);
                        }

                        foreach ($connections->get($rule->id, collect()) as $connection) {
                            DB::table('ai_rule_connections')->insert([
                                'ai_rule_id' => $ruleId,
                                'from_block_id' => $connection->from_block_id === null ? null : $blockIds[$connection->from_block_id],
                                'exit' => $connection->exit,
                                'to_block_id' => $blockIds[$connection->to_block_id],
                            ]);
                        }
                    }

                    DB::table('ai_rule_lines')->insert([
                        'property_id' => $propertyId,
                        'position' => $position + 1,
                        'channel' => null,
                        'text' => $ruleBlocks->first()->wording,
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        $defaultVersionId = DB::table('ai_rule_versions')
            ->join('ai_templates', 'ai_templates.id', '=', 'ai_rule_versions.ai_template_id')
            ->where('ai_templates.key', 'default')
            ->where('ai_rule_versions.number', 1)
            ->value('ai_rule_versions.id');

        if ($defaultVersionId === null) {
            return;
        }

        $propertyIds = DB::table('ai_rule_versions')
            ->where('based_on_version_id', $defaultVersionId)
            ->where('number', 1)
            ->pluck('property_id');

        DB::transaction(function () use ($propertyIds): void {
            DB::table('ai_rule_lines')->whereIn('property_id', $propertyIds)->delete();
            DB::table('ai_rule_versions')->whereIn('property_id', $propertyIds)->delete();
        });
    }
};
