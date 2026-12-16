<?php

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\AiTemplateUpdateData;
use App\Data\AiAssistant\AiTemplateUpdateRowData;
use App\Data\Shared\BadgeData;
use App\Enums\AiRuleTrigger;
use App\Enums\AiRuleUpdateKind;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\Property;
use LogicException;

/**
 * Compares the template version a property's rules are based on with the template's live version, rule by rule by
 * `key`, against the property's own rules (its draft, else its live version). Rules match on the line the AI reads, so
 * moving a block is not a change. See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 *
 * @phpstan-type Change array{kind: AiRuleUpdateKind, key: string, from: AiRule|null, to: AiRule|null, property: AiRule|null, ticked: bool}
 */
class AiTemplateUpdateComparison
{
    public function __construct(private readonly AiRuleLineBuilder $lineBuilder) {}

    /**
     * The update Compare shows, or null when the property is on its template's live version.
     */
    public function forProperty(Property $property): ?AiTemplateUpdateData
    {
        $current = AiRuleVersion::query()->where('property_id', $property->id)->draft()->first()
            ?? $this->lineBuilder->livePropertyVersion($property);
        $update = $current === null ? null : $this->changes($current);

        if ($update === null) {
            return null;
        }

        return new AiTemplateUpdateData(
            templateName: (string) $update['to']->template?->name,
            fromNumber: (int) $update['from']->number,
            toNumber: (int) $update['to']->number,
            rows: array_map(fn (array $change): AiTemplateUpdateRowData => new AiTemplateUpdateRowData(
                key: $change['key'],
                kind: BadgeData::fromAiRuleUpdateKind($change['kind']),
                description: $change['kind']->description(),
                label: $this->label($change['to'] ?? $change['property'] ?? $change['from']),
                templateLine: $change['to'] === null ? null : $this->line($change['to']),
                propertyLine: $change['property'] === null ? null : $this->line($change['property']),
                isChoice: $change['kind']->isChoice(),
                ticked: $change['ticked'],
            ), $update['changes']),
        );
    }

    /**
     * How a property version's rules differ from its template's live version, or null when it is already on it.
     *
     * @return array{from: AiRuleVersion, to: AiRuleVersion, changes: list<Change>}|null
     */
    public function changes(AiRuleVersion $current): ?array
    {
        $from = $current->basedOn()->with(['template', 'rules.blocks.needs', 'rules.connections'])->first();
        $to = $from?->template?->liveVersion()->with(['template', 'rules.blocks.needs', 'rules.connections'])->first();

        if ($from === null || $to === null || $to->number <= $from->number) {
            return null;
        }

        $current->loadMissing(['rules.blocks.needs', 'rules.connections']);
        $fromRules = $from->rules->keyBy('key');
        $toRules = $to->rules->keyBy('key');
        $propertyRules = $current->rules->keyBy('key');

        $keys = $this->lineBuilder->inPromptOrder($to->rules)->pluck('key')
            ->merge($this->lineBuilder->inPromptOrder($from->rules)->pluck('key'))
            ->unique();

        $lockedSinceKeys = $this->lineBuilder->lockedKeysBetween($from, $to);
        $changes = [];

        foreach ($keys as $key) {
            $change = $this->change($key, $fromRules->get($key), $toRules->get($key), $propertyRules->get($key), in_array($key, $lockedSinceKeys, true));

            if ($change !== null) {
                $changes[] = $change;
            }
        }

        return ['from' => $from, 'to' => $to, 'changes' => $changes];
    }

    /**
     * @param  bool  $lockedSince  The rule was locked in some version from `$from` on, so it reached guests From template.
     * @return Change|null
     */
    private function change(string $key, ?AiRule $from, ?AiRule $to, ?AiRule $property, bool $lockedSince): ?array
    {
        $kind = match (true) {
            $lockedSince && $to !== null && ! $to->is_locked && $property === null => AiRuleUpdateKind::NowUnlocked,
            $from === null && $to !== null && ! $to->is_locked && $property === null => AiRuleUpdateKind::New,
            $from !== null && $to === null && $property !== null && ! $from->is_locked => AiRuleUpdateKind::Removed,
            $from !== null && $to !== null && ! $from->is_locked && $to->is_locked && $property !== null => AiRuleUpdateKind::NowLocked,
            $from !== null && $to !== null && ! $from->is_locked && ! $to->is_locked && $property !== null
                && $this->line($from) !== $this->line($to) && $this->line($property) !== $this->line($to) => $this->line($property) === $this->line($from)
                    ? AiRuleUpdateKind::Changed
                    : AiRuleUpdateKind::ChangedHereToo,
            default => null,
        };

        if ($kind === null) {
            return null;
        }

        $editedHere = $from !== null && $property !== null && $this->line($property) !== $this->line($from);

        return [
            'kind' => $kind,
            'key' => $key,
            'from' => $from,
            'to' => $to,
            'property' => $property,
            'ticked' => match ($kind) {
                AiRuleUpdateKind::ChangedHereToo => false,
                AiRuleUpdateKind::Removed => ! $editedHere,
                default => true,
            },
        ];
    }

    private function label(AiRule $rule): string
    {
        $startBlockId = $rule->connections->firstWhere('from_block_id', null)?->to_block_id;
        $label = $rule->trigger === AiRuleTrigger::When
            ? trim((string) $rule->question)
            : trim((string) $rule->blocks->firstWhere('id', $startBlockId)?->name);

        return $label !== '' ? $label : __('New rule');
    }

    /**
     * The line the AI reads, or null when the flow cannot be built.
     */
    private function line(AiRule $rule): ?string
    {
        try {
            return $this->lineBuilder->line($rule);
        } catch (LogicException) {
            return null;
        }
    }
}
