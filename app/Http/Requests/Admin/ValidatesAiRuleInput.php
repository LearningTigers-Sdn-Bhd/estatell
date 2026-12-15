<?php

namespace App\Http\Requests\Admin;

use App\Enums\AiRuleBlockKind;
use App\Enums\AiTool;
use Illuminate\Validation\Rule;

/**
 * The fields of one rule as the AI template canvas sends it. See docs/35-ai-assistant/08-ai-templates-admin.md#inputs.
 */
trait ValidatesAiRuleInput
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function ruleShapeRules(string $prefix): array
    {
        return [
            "{$prefix}.blocks" => ['required', 'array', 'min:1', 'max:100'],
            "{$prefix}.blocks.*.ref" => ['required', 'string', 'max:40'],
            "{$prefix}.blocks.*.kind" => ['required', Rule::enum(AiRuleBlockKind::class)],
            "{$prefix}.blocks.*.name" => ['required', 'string', 'max:100'],
            "{$prefix}.blocks.*.wording" => ['nullable', 'string', 'max:1000'],
            "{$prefix}.blocks.*.tool" => ['nullable', Rule::enum(AiTool::class)],
            "{$prefix}.blocks.*.x" => ['required', 'integer', 'between:-100000,100000'],
            "{$prefix}.blocks.*.y" => ['required', 'integer', 'between:-100000,100000'],
            "{$prefix}.arrows" => ['present', 'array', 'max:200'],
            "{$prefix}.arrows.*.from" => ['required', 'string', 'max:40'],
            "{$prefix}.arrows.*.exit" => ['required', 'string', 'max:40'],
            "{$prefix}.arrows.*.to" => ['required', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'rules.*.blocks.*.name' => __('name on the canvas'),
            'rules.*.blocks.*.wording' => __('wording'),
            'rule.blocks.*.name' => __('name on the canvas'),
            'rule.blocks.*.wording' => __('wording'),
        ];
    }
}
