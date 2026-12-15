<?php

namespace App\Services\AiAssistant;

use App\Enums\AiRuleBlockKind;
use App\Enums\AiRuleTrigger;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleConnection;
use App\Models\AiRuleVersion;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Turns a property's rules into the finished lines of its prompt: its live version's Copied and Own rules plus the
 * locked rules of its template's live version, each rule one line: the Always rules first, then the When rules. Throws
 * a LogicException, naming the block, for a flow it cannot build. See docs/35-ai-assistant/07-ai-templates.md#building-the-lines.
 */
class AiRuleLineBuilder
{
    private const string STEP = ', then ';

    private const string AFTER_CHOICE = '; then ';

    /**
     * The lines in prompt order, or null when the property has no published rules.
     *
     * @return list<array{position: int, channel: string|null, text: string, tools: list<AiTool>}>|null
     */
    public function forProperty(Property $property): ?array
    {
        $version = $this->liveVersion(AiRuleVersion::query()->where('property_id', $property->id));

        if ($version === null) {
            return null;
        }

        $linked = $this->linkedRules($version);
        $linkedKeys = $linked->pluck('key')->all();
        $own = $version->rules->reject(fn (AiRule $rule): bool => in_array($rule->key, $linkedKeys, true));

        $rules = $linked->map(fn (AiRule $rule): array => ['rule' => $rule, 'fromTemplate' => 0])
            ->concat($own->map(fn (AiRule $rule): array => ['rule' => $rule, 'fromTemplate' => 1]))
            ->sortBy([
                fn (array $a, array $b): int => $this->triggerOrder($a['rule']) <=> $this->triggerOrder($b['rule']),
                fn (array $a, array $b): int => $a['rule']->position <=> $b['rule']->position,
                fn (array $a, array $b): int => $a['fromTemplate'] <=> $b['fromTemplate'],
                fn (array $a, array $b): int => $a['rule']->id <=> $b['rule']->id,
            ])
            ->values();

        return $this->lines($rules->map(fn (array $item): AiRule => $item['rule']));
    }

    /**
     * The lines of every rule of one version, such as a template version, in prompt order.
     *
     * @return list<array{position: int, channel: string|null, text: string, tools: list<AiTool>}>
     */
    public function forVersion(AiRuleVersion $version): array
    {
        $version->loadMissing(['rules.blocks', 'rules.connections']);

        return $this->lines($this->inPromptOrder($version->rules));
    }

    /**
     * The rules as the prompt lists them: the Always rules, then the When rules, each in position order.
     *
     * @param  Collection<int, AiRule>  $rules
     * @return Collection<int, AiRule>
     */
    public function inPromptOrder(Collection $rules): Collection
    {
        return $rules->sortBy([
            fn (AiRule $a, AiRule $b): int => $this->triggerOrder($a) <=> $this->triggerOrder($b),
            fn (AiRule $a, AiRule $b): int => $a->position <=> $b->position,
            fn (AiRule $a, AiRule $b): int => $a->id <=> $b->id,
        ])->values();
    }

    private function triggerOrder(AiRule $rule): int
    {
        return $rule->trigger === AiRuleTrigger::Always ? 0 : 1;
    }

    /**
     * @param  Collection<int, AiRule>  $rules
     * @return list<array{position: int, channel: string|null, text: string, tools: list<AiTool>}>
     */
    private function lines(Collection $rules): array
    {
        return array_values($rules->values()->map(fn (AiRule $rule, int $index): array => [
            'position' => $index + 1,
            'channel' => null,
            'text' => $this->line($rule),
            'tools' => [],
        ])->all());
    }

    /**
     * The one line a rule adds to the prompt.
     */
    public function line(AiRule $rule): string
    {
        $blocks = $rule->blocks->keyBy('id');
        $exits = $rule->connections->whereNotNull('from_block_id')->groupBy('from_block_id')
            ->map(fn (Collection $connections): array => $connections->pluck('to_block_id', 'exit')->all());

        $start = $rule->connections->first(fn (AiRuleConnection $connection): bool => $connection->from_block_id === null);
        $first = $start === null ? null : $blocks->get($start->to_block_id);

        if ($first === null) {
            throw new LogicException("Rule [{$rule->key}] has no first block.");
        }

        $flow = ['blocks' => $blocks->all(), 'exits' => $exits->all()];
        [$steps, $merge] = $this->sequence($flow, $first, []);

        if ($merge !== null) {
            [$steps] = $this->continueAfter($flow, $merge, $steps, self::STEP, []);
        }

        if ($steps === '') {
            throw new LogicException("Rule [{$rule->key}] has no step.");
        }

        if ($rule->trigger === AiRuleTrigger::Always) {
            return $this->finish($steps);
        }

        $question = trim((string) $rule->question);

        if ($question === '') {
            throw new LogicException("Rule [{$rule->key}] has no question.");
        }

        return $this->finish('When the guest '.$question.': '.$steps);
    }

    /**
     * The text of the steps from a block on, and the Merge it stopped at (null when the path ended).
     *
     * @param  array{blocks: array<int, AiRuleBlock>, exits: array<int, array<string, int>>}  $flow
     * @param  list<int>  $path
     * @return array{0: string, 1: AiRuleBlock|null}
     */
    private function sequence(array $flow, ?AiRuleBlock $block, array $path): array
    {
        if ($block === null) {
            return ['', null];
        }

        if (in_array($block->id, $path, true)) {
            throw new LogicException("Block [{$block->name}] leads back to itself.");
        }

        $path[] = $block->id;

        return match ($block->kind) {
            AiRuleBlockKind::Merge => ['', $block],
            AiRuleBlockKind::Step => $this->step($flow, $block, $path),
            AiRuleBlockKind::If => $this->choice($flow, $block, $path),
            default => throw new LogicException("Block [{$block->name}] of kind [{$block->kind->value}] cannot be built here."),
        };
    }

    /**
     * @param  array{blocks: array<int, AiRuleBlock>, exits: array<int, array<string, int>>}  $flow
     * @param  list<int>  $path
     * @return array{0: string, 1: AiRuleBlock|null}
     */
    private function step(array $flow, AiRuleBlock $block, array $path): array
    {
        [$rest, $merge] = $this->sequence($flow, $this->next($flow, $block, 'next'), $path);

        return [$this->join($this->wording($block), $rest, self::STEP), $merge];
    }

    /**
     * "if {wording}, {yes}; otherwise, {else}". The steps after a Merge both branches reach come after the whole choice;
     * a Merge only one branch reaches is part of that branch.
     *
     * @param  array{blocks: array<int, AiRuleBlock>, exits: array<int, array<string, int>>}  $flow
     * @param  list<int>  $path
     * @return array{0: string, 1: AiRuleBlock|null}
     */
    private function choice(array $flow, AiRuleBlock $block, array $path): array
    {
        [$yes, $yesMerge] = $this->sequence($flow, $this->next($flow, $block, 'yes'), $path);
        [$else, $elseMerge] = $this->sequence($flow, $this->next($flow, $block, 'else'), $path);

        if ($yesMerge !== null && $elseMerge !== null && $yesMerge->id !== $elseMerge->id) {
            throw new LogicException("Block [{$block->name}] has branches that end at different Merge blocks.");
        }

        $shared = $yesMerge !== null && $elseMerge !== null ? $yesMerge : null;

        if ($shared === null && $yesMerge !== null) {
            [$yes] = $this->continueAfter($flow, $yesMerge, $yes, self::STEP, $path);
        }

        if ($shared === null && $elseMerge !== null) {
            [$else] = $this->continueAfter($flow, $elseMerge, $else, self::STEP, $path);
        }

        if ($yes === '') {
            throw new LogicException("Block [{$block->name}] has no Yes step.");
        }

        $text = 'if '.$this->wording($block).', '.$yes.($else === '' ? '' : '; otherwise, '.$else);

        if ($shared === null) {
            return [$text, null];
        }

        return $this->continueAfter($flow, $shared, $text, self::AFTER_CHOICE, $path);
    }

    /**
     * Adds the steps after a Merge to the text before it.
     *
     * @param  array{blocks: array<int, AiRuleBlock>, exits: array<int, array<string, int>>}  $flow
     * @param  list<int>  $path
     * @return array{0: string, 1: AiRuleBlock|null}
     */
    private function continueAfter(array $flow, AiRuleBlock $merge, string $text, string $separator, array $path): array
    {
        if (in_array($merge->id, $path, true)) {
            throw new LogicException("Block [{$merge->name}] leads back to itself.");
        }

        $path[] = $merge->id;
        [$rest, $nextMerge] = $this->sequence($flow, $this->next($flow, $merge, 'next'), $path);

        return [$this->join($text, $rest, $separator), $nextMerge];
    }

    /**
     * The block an exit leads to, or null when it has no arrow.
     *
     * @param  array{blocks: array<int, AiRuleBlock>, exits: array<int, array<string, int>>}  $flow
     */
    private function next(array $flow, AiRuleBlock $block, string $exit): ?AiRuleBlock
    {
        $toBlockId = $flow['exits'][$block->id][$exit] ?? null;

        return $toBlockId === null ? null : ($flow['blocks'][$toBlockId] ?? null);
    }

    private function wording(AiRuleBlock $block): string
    {
        $wording = trim((string) $block->wording);

        if ($wording === '') {
            throw new LogicException("Block [{$block->name}] has no text.");
        }

        return $wording;
    }

    private function join(string $first, string $second, string $separator): string
    {
        if ($first === '' || $second === '') {
            return $first.$second;
        }

        return $first.$separator.$second;
    }

    /**
     * A capital first letter, and a full stop unless the line already ends a sentence.
     */
    private function finish(string $line): string
    {
        $line = ucfirst($line);

        return in_array(mb_substr($line, -1), ['.', '!', '?'], true) ? $line : $line.'.';
    }

    /**
     * The newest published version of the query, with what building needs.
     *
     * @param  Builder<AiRuleVersion>  $query
     */
    private function liveVersion(Builder $query): ?AiRuleVersion
    {
        return $query->published()
            ->orderByDesc('number')
            ->with(['rules.blocks', 'rules.connections'])
            ->first();
    }

    /**
     * The template rules a property uses as they are: the locked rules of its template's live version, plus a rule that
     * was locked in the version the property is based on and is unlocked now, until the property takes its own copy.
     *
     * @return Collection<int, AiRule>
     */
    private function linkedRules(AiRuleVersion $version): Collection
    {
        $basedOn = $version->basedOn;
        $templateId = $basedOn?->ai_template_id;

        if ($basedOn === null || $templateId === null) {
            return collect();
        }

        $templateVersion = $this->liveVersion(AiRuleVersion::query()->where('ai_template_id', $templateId));

        if ($templateVersion === null) {
            return collect();
        }

        $wasLocked = $basedOn->rules()->where('is_locked', true)->pluck('key')->all();
        $copied = $version->rules->pluck('key')->all();

        return $templateVersion->rules
            ->filter(fn (AiRule $rule): bool => $rule->is_locked
                || (in_array($rule->key, $wasLocked, true) && ! in_array($rule->key, $copied, true)))
            ->values();
    }
}
