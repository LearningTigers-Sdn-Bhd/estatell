<?php

namespace App\Services\AiAssistant;

use App\Enums\AiTool;
use App\Models\AiRuleLine;
use App\Models\AiRuleLineTool;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * The rule lines a property's AI assistant follows: its own published lines, or the Default template's live rules when
 * it has none, so a chat is never without rules. See docs/35-ai-assistant/07-ai-templates.md#building-the-lines.
 */
class PropertyAiRuleLines
{
    public function __construct(private readonly AiRuleLineBuilder $builder) {}

    /**
     * The lines in prompt order, without a line that calls a tool the chat does not have. See
     * docs/35-ai-assistant/07-ai-templates.md#tool-block.
     *
     * @param  list<AiTool>  $chatTools
     * @return list<string>
     *
     * @throws LogicException When the property has no lines and Default has no live version. Default cannot be deleted, so
     *                        this is a broken database, and a chat must not go on without its safety rules.
     */
    public function forProperty(Property $property, array $chatTools): array
    {
        $lines = AiRuleLine::query()
            ->where('property_id', $property->id)
            ->with('tools')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (AiRuleLine $line): array => ['text' => $line->text, 'tools' => array_values($line->tools->map(fn (AiRuleLineTool $row): AiTool => $row->tool)->all())])
            ->all();

        if ($lines === []) {
            $default = $this->defaultVersion();

            if ($default === null) {
                throw new LogicException('The Default AI template has no published version.');
            }

            $lines = $this->builder->forVersion($default);
        }

        return $this->fitting($lines, $chatTools);
    }

    /**
     * The texts of the lines whose tools the chat has, in the same order.
     *
     * @param  array<int, array{text: string, tools: list<AiTool>, ...}>  $lines
     * @param  list<AiTool>  $chatTools
     * @return list<string>
     */
    public function fitting(array $lines, array $chatTools): array
    {
        return array_values(array_map(
            fn (array $line): string => $line['text'],
            array_filter($lines, fn (array $line): bool => array_diff(
                array_map(fn (AiTool $tool): string => $tool->value, $line['tools']),
                array_map(fn (AiTool $tool): string => $tool->value, $chatTools),
            ) === []),
        ));
    }

    /**
     * The live version of the Default template, or null when it has none.
     */
    public function defaultVersion(): ?AiRuleVersion
    {
        return AiRuleVersion::query()
            ->whereHas('template', fn (Builder $query) => $query->where('key', AiTemplate::DEFAULT_KEY))
            ->published()
            ->orderByDesc('number')
            ->first();
    }
}
