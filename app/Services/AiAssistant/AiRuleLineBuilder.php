<?php

namespace App\Services\AiAssistant;

use App\Enums\AiRuleBlockKind;
use App\Enums\AiRuleTrigger;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleBlock;
use App\Models\AiRuleBlockNeed;
use App\Models\AiRuleConnection;
use App\Models\AiRuleVersion;
use App\Models\Property;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Turns a property's rules into the finished lines of its prompt: its live version's Property copy and Property only
 * rules plus the From template rules of its template's live version, each rule one line: the Always rules first, then the When rules. Throws
 * a LogicException, naming the block, for a flow it cannot build. See docs/35-ai-assistant/07-ai-templates.md#building-the-lines.
 */
class AiRuleLineBuilder
{
    private const string STEP = ', then ';

    private const string AFTER_CHOICE = '; then ';

    /**
     * The lines in prompt order, or null when the property has no published rules.
     *
     * @return list<array{position: int, text: string, tools: list<AiTool>}>|null
     */
    public function forProperty(Property $property): ?array
    {
        $version = $this->livePropertyVersion($property);

        return $version === null ? null : $this->lines($this->propertyRules($version));
    }

    /**
     * The property's newest published version, with what building needs, or null when it has none.
     */
    public function livePropertyVersion(Property $property): ?AiRuleVersion
    {
        return $this->liveVersion(AiRuleVersion::query()->where('property_id', $property->id));
    }

    /**
     * The rules a property version gives, in prompt order: the template's From template rules (their version is the
     * template's) and the version's Property copy and Property only rules, less a copy of a From template rule.
     *
     * @return Collection<int, AiRule>
     */
    public function propertyRules(AiRuleVersion $version): Collection
    {
        $fromTemplate = $this->fromTemplateRules($version);
        $fromTemplateKeys = $fromTemplate->pluck('key')->all();
        $propertyRules = $version->rules->reject(fn (AiRule $rule): bool => in_array($rule->key, $fromTemplateKeys, true));

        $rules = $fromTemplate->map(fn (AiRule $rule): array => ['rule' => $rule, 'fromTemplate' => 0])
            ->concat($propertyRules->map(fn (AiRule $rule): array => ['rule' => $rule, 'fromTemplate' => 1]))
            ->sortBy([
                fn (array $a, array $b): int => $this->triggerOrder($a['rule']) <=> $this->triggerOrder($b['rule']),
                fn (array $a, array $b): int => $a['rule']->position <=> $b['rule']->position,
                fn (array $a, array $b): int => $a['fromTemplate'] <=> $b['fromTemplate'],
                fn (array $a, array $b): int => $a['rule']->id <=> $b['rule']->id,
            ])
            ->values();

        return $rules->map(fn (array $item): AiRule => $item['rule']);
    }

    /**
     * The lines of every rule of one version, such as a template version, in prompt order.
     *
     * @return list<array{position: int, text: string, tools: list<AiTool>}>
     */
    public function forVersion(AiRuleVersion $version): array
    {
        $version->loadMissing(['rules.blocks.needs', 'rules.connections']);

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
     * @return list<array{position: int, text: string, tools: list<AiTool>}>
     */
    private function lines(Collection $rules): array
    {
        return array_values($rules->values()->map(fn (AiRule $rule, int $index): array => [
            'position' => $index + 1,
            'text' => $this->line($rule),
            'tools' => $this->tools($rule),
        ])->all());
    }

    /**
     * The tools a rule calls, once each, in block order. A chat that lacks one of them leaves the rule out.
     *
     * @return list<AiTool>
     */
    public function tools(AiRule $rule): array
    {
        $tools = [];

        foreach ($rule->blocks->sortBy('id') as $block) {
            if ($block->kind === AiRuleBlockKind::Tool && $block->tool !== null && ! in_array($block->tool, $tools, true)) {
                $tools[] = $block->tool;
            }
        }

        return $tools;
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
            $steps = $this->continueToEnd($flow, $merge, $steps, []);
        }

        if ($steps === '') {
            throw new AiRuleFlowProblem(
                "Rule [{$rule->key}] has no step.",
                __('This rule has no step. Add a block after the Merge.'),
            );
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
            AiRuleBlockKind::Merge => ['', $this->lastMerge($flow, $block, $path)],
            AiRuleBlockKind::Step => $this->step($flow, $block, $path),
            AiRuleBlockKind::If => $this->choice($flow, $block, $path),
            AiRuleBlockKind::Tool => $this->tool($flow, $block, $path),
            AiRuleBlockKind::Need => $this->need($flow, $block, $path),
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
            throw $this->differentMerges($block);
        }

        $shared = $yesMerge !== null && $elseMerge !== null ? $yesMerge : null;

        if ($shared === null && $yesMerge !== null) {
            $yes = $this->continueToEnd($flow, $yesMerge, $yes, $path);
        }

        if ($shared === null && $elseMerge !== null) {
            $else = $this->continueToEnd($flow, $elseMerge, $else, $path);
        }

        if ($yes === '') {
            throw new AiRuleFlowProblem(
                "Block [{$block->name}] has no Yes step.",
                __('":name" has no step on Yes. Add a block between Yes and the Merge.', ['name' => $block->name]),
                $block,
            );
        }

        $text = 'if '.$this->wording($block).', '.$yes.($else === '' ? '' : '; otherwise, '.$else);

        if ($shared === null) {
            return [$text, null];
        }

        return $this->continueAfter($flow, $shared, $text, self::AFTER_CHOICE, $path);
    }

    /**
     * "call {tool}; when it finds something, {found}; when it finds nothing, {none}", or "call {tool}, then {next}" for a
     * tool with one exit. The tool's code name is used, because that is the name the model sees. Either branch may stay
     * empty. A Merge both branches reach is handled as after an IF. See docs/35-ai-assistant/07-ai-templates.md#tool-block.
     *
     * @param  array{blocks: array<int, AiRuleBlock>, exits: array<int, array<string, int>>}  $flow
     * @param  list<int>  $path
     * @return array{0: string, 1: AiRuleBlock|null}
     */
    private function tool(array $flow, AiRuleBlock $block, array $path): array
    {
        if ($block->tool === null) {
            throw new LogicException("Block [{$block->name}] has no tool.");
        }

        $call = 'call '.$block->tool->value;

        if ($block->tool->exits() === ['next']) {
            [$rest, $merge] = $this->sequence($flow, $this->next($flow, $block, 'next'), $path);

            return [$this->join($call, $rest, self::STEP), $merge];
        }

        [$found, $foundMerge] = $this->sequence($flow, $this->next($flow, $block, 'found'), $path);
        [$none, $noneMerge] = $this->sequence($flow, $this->next($flow, $block, 'none'), $path);

        if ($foundMerge !== null && $noneMerge !== null && $foundMerge->id !== $noneMerge->id) {
            throw $this->differentMerges($block);
        }

        $shared = $foundMerge !== null && $noneMerge !== null ? $foundMerge : null;

        if ($shared === null && $foundMerge !== null) {
            $found = $this->continueToEnd($flow, $foundMerge, $found, $path);
        }

        if ($shared === null && $noneMerge !== null) {
            $none = $this->continueToEnd($flow, $noneMerge, $none, $path);
        }

        $text = $call
            .($found === '' ? '' : '; when it finds something, '.$found)
            .($none === '' ? '' : '; when it finds nothing, '.$none);

        if ($shared === null) {
            return [$text, null];
        }

        return $this->continueAfter($flow, $shared, $text, self::AFTER_CHOICE, $path);
    }

    /**
     * "first make sure you know {a}, {b} and {c}, and ask for the missing ones; then {next}". See
     * docs/35-ai-assistant/07-ai-templates.md#need-block.
     *
     * @param  array{blocks: array<int, AiRuleBlock>, exits: array<int, array<string, int>>}  $flow
     * @param  list<int>  $path
     * @return array{0: string, 1: AiRuleBlock|null}
     */
    private function need(array $flow, AiRuleBlock $block, array $path): array
    {
        $next = $this->next($flow, $block, 'next');
        $details = $this->needDetails($block, $next);

        if ($details === []) {
            throw new LogicException("Block [{$block->name}] has nothing to ask.");
        }

        $text = 'first make sure you know '.$this->listOf($details)
            .(count($details) === 1 ? ', and ask for it if it is missing' : ', and ask for the missing ones');
        [$rest, $merge] = $this->sequence($flow, $next, $path);

        return [$this->join($text, $rest, self::AFTER_CHOICE), $merge];
    }

    /**
     * What a NEED block asks for: the guest details of the TOOL right after it, then the admin's own, in order. Needs
     * the block's `needs` loaded.
     *
     * @return list<string>
     */
    public function needDetails(AiRuleBlock $block, ?AiRuleBlock $next): array
    {
        $fromTool = $next?->kind === AiRuleBlockKind::Tool && $next->tool !== null
            ? array_values($next->tool->guestNeeds())
            : [];

        $own = $block->needs->sortBy('position')
            ->map(fn (AiRuleBlockNeed $need): string => trim($need->wording))
            ->filter(fn (string $wording): bool => $wording !== '')
            ->values()
            ->all();

        return [...$fromTool, ...$own];
    }

    /**
     * "a", "a and b", or "a, b and c".
     *
     * @param  non-empty-list<string>  $items
     */
    private function listOf(array $items): string
    {
        $last = array_pop($items);

        return $items === [] ? $last : implode(', ', $items).' and '.$last;
    }

    private function differentMerges(AiRuleBlock $block): AiRuleFlowProblem
    {
        return new AiRuleFlowProblem(
            "Block [{$block->name}] has branches that end at different Merge blocks.",
            __('The branches of ":name" end at different Merge blocks. Connect them to the same Merge.', ['name' => $block->name]),
            $block,
        );
    }

    /**
     * The last of the Merge blocks that follow each other directly: they join the same arrows, so they count as one.
     *
     * @param  array{blocks: array<int, AiRuleBlock>, exits: array<int, array<string, int>>}  $flow
     * @param  list<int>  $path
     */
    private function lastMerge(array $flow, AiRuleBlock $merge, array $path): AiRuleBlock
    {
        $next = $this->next($flow, $merge, 'next');

        while ($next?->kind === AiRuleBlockKind::Merge) {
            if (in_array($next->id, $path, true)) {
                throw new LogicException("Block [{$next->name}] leads back to itself.");
            }

            $path[] = $next->id;
            $merge = $next;
            $next = $this->next($flow, $merge, 'next');
        }

        return $merge;
    }

    /**
     * Adds every step after a Merge to the text before it, through any later Merge, until the path ends.
     *
     * @param  array{blocks: array<int, AiRuleBlock>, exits: array<int, array<string, int>>}  $flow
     * @param  list<int>  $path
     */
    private function continueToEnd(array $flow, AiRuleBlock $merge, string $text, array $path): string
    {
        while ($merge !== null) {
            [$text, $nextMerge] = $this->continueAfter($flow, $merge, $text, self::STEP, $path);
            $path[] = $merge->id;
            $merge = $nextMerge;
        }

        return $text;
    }

    /**
     * Adds the steps after a Merge to the text before it, up to the next Merge.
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
            ->with(['rules.blocks.needs', 'rules.connections'])
            ->first();
    }

    /**
     * The template rules a property uses as they are: the locked rules of its template's live version, plus a rule that
     * was locked in any version since the one the property is based on and is unlocked now, until the property takes its
     * own copy.
     *
     * @return Collection<int, AiRule>
     */
    private function fromTemplateRules(AiRuleVersion $version): Collection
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

        $wasLocked = $this->lockedKeysBetween($basedOn, $templateVersion);
        $propertyKeys = $version->rules->pluck('key')->all();

        return $templateVersion->rules
            ->filter(fn (AiRule $rule): bool => $rule->is_locked
                || (in_array($rule->key, $wasLocked, true) && ! in_array($rule->key, $propertyKeys, true)))
            ->values();
    }

    /**
     * The keys of the rules that were locked in any published version of a template from one version to another.
     *
     * @return list<string>
     */
    public function lockedKeysBetween(AiRuleVersion $from, AiRuleVersion $to): array
    {
        return array_values(AiRule::query()
            ->where('is_locked', true)
            ->whereHas('version', fn (Builder $query) => $query
                ->where('ai_template_id', $from->ai_template_id)
                ->whereBetween('number', [$from->number, $to->number]))
            ->distinct()
            ->pluck('key')
            ->all());
    }
}
