import {
    blockExits,
    exitLabels,
} from '@/components/pms/ai-templates/ai-flow-blocks';
import {
    addSpots,
    ROW,
    ruleLabel,
    startArrow,
    triggerLabels,
    withRoomForAlways,
} from '@/components/pms/ai-templates/ai-flow-triggers';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;
type Block = App.Data.AiAssistant.AiRuleBlockCanvasData;
type Tool = App.Data.AiAssistant.AiToolOptionData;

/** The kinds the ADD list offers. */
export const addableKinds = ['step', 'need', 'if', 'tool', 'merge'] as const;

export type AddableKind = (typeof addableKinds)[number];

export const kindLabels = new Map<AddableKind, string>([
    ['step', 'Step'],
    ['need', 'Need'],
    ['if', 'If'],
    ['tool', 'Tool'],
    ['merge', 'Merge'],
]);

/** What each kind does, in one line. */
export const kindHelp = new Map<AddableKind, string>([
    ['step', 'What the AI should do'],
    ['need', 'Details to ask the guest for first'],
    ['if', 'A choice, with Yes and Else'],
    ['tool', 'Calls a tool, with Found and None'],
    ['merge', 'Joins arrows into one'],
]);

/** The kinds a rule can start with. A Merge has nothing to join there yet. */
export const firstBlockKinds = addableKinds.filter((kind) => kind !== 'merge');

/**
 * What the side panel shows: a block, an arrow, or a trigger with one of its rules picked or none.
 */
export type Picked =
    | { type: 'block'; blockId: number }
    | { type: 'arrow'; arrowId: number }
    | { type: 'trigger'; trigger: Trigger; ruleKey: string | null };

/** A change to the rules, or the reason it was refused. `notice` says what else happened, such as an added Merge. */
export type EditResult =
    | { rules: Rule[]; picked?: Picked; notice?: string }
    | { refusal: string };

/** Where an arrow starts: an exit of a block, the question of a When rule, or a trigger. */
export type ArrowStart =
    | { blockId: number; exit: string }
    | { ruleKey: string }
    | { trigger: Trigger };

/** How far a new block sits to the right of the block it follows. */
const STEP_X = 320;

/**
 * A new id below every id on screen. Saved rows have positive ids; new ones are negative until the save, where the
 * server reads them as new. Rules, blocks and arrows share the count, so an id is never used twice.
 */
function nextId(rules: Rule[]): number {
    const ids = rules.flatMap((rule) => [
        rule.id,
        ...rule.blocks.map((block) => block.id),
        ...rule.arrows.map((arrow) => arrow.id),
    ]);

    return Math.min(0, ...ids) - 1;
}

function newBlock(id: number, kind: AddableKind, x: number, y: number): Block {
    return {
        id,
        kind,
        kindLabel: kindLabels.get(kind) ?? kind,
        name: kind === 'merge' ? 'Merge' : `New ${kind}`,
        wording: null,
        tool: null,
        needs: [],
        exits: blockExits.get(kind) ?? [],
        x,
        y,
    };
}

/**
 * The details a NEED block asks for that come from the TOOL right after it, with that tool. Nothing when another kind of
 * block, or no block, comes next. See docs/35-ai-assistant/07-ai-templates.md#need-block.
 */
export function needToolDetails(
    rule: Rule,
    block: Block,
    tools: Tool[],
): { tool: Tool | null; details: string[] } {
    const nextId = rule.arrows.find(
        (arrow) => arrow.fromBlockId === block.id && arrow.exit === 'next',
    )?.toBlockId;
    const next = rule.blocks.find((candidate) => candidate.id === nextId);
    const tool =
        next?.kind === 'tool'
            ? (tools.find((option) => option.value === next.tool) ?? null)
            : null;

    return { tool, details: tool?.guestNeeds ?? [] };
}

function ruleOf(rules: Rule[], blockId: number): Rule | undefined {
    return rules.find((rule) =>
        rule.blocks.some((block) => block.id === blockId),
    );
}

function replaceRule(rules: Rule[], changed: Rule): Rule[] {
    return rules.map((rule) => (rule.key === changed.key ? changed : rule));
}

/** The exits of a block no arrow leaves from yet, in order. */
export function freeExits(rule: Rule, block: Block): string[] {
    return block.exits.filter(
        (exit) =>
            !rule.arrows.some(
                (arrow) =>
                    arrow.fromBlockId === block.id && arrow.exit === exit,
            ),
    );
}

/** Why Step, If or Merge cannot be added at the picked place, or null when they can. */
export function addAfterRefusal(
    rules: Rule[],
    picked: Picked | null,
): string | null {
    if (picked?.type === 'trigger') {
        const rule = rules.find(
            (candidate) => candidate.key === picked.ruleKey,
        );

        if (!rule) {
            return 'Pick a block first';
        }

        return startArrow(rule)
            ? `"${ruleLabel(rule)}" has no free exit`
            : null;
    }

    const blockId = picked?.type === 'block' ? picked.blockId : null;
    const rule = blockId === null ? undefined : ruleOf(rules, blockId);
    const block = rule?.blocks.find((candidate) => candidate.id === blockId);

    if (!rule || !block) {
        return 'Pick a block first';
    }

    if (freeExits(rule, block).length === 0) {
        return `"${block.name}" has no free exit`;
    }

    return null;
}

/** Puts a new block after the trigger of a rule without a first block, where its dashed box is. */
function withFirstBlock(
    rules: Rule[],
    rule: Rule,
    kind: AddableKind,
): { rules: Rule[]; blockId: number } {
    const blockId = nextId(rules);
    const { x, y } = addSpots(rules).steps[rule.key];

    return {
        rules: replaceRule(rules, {
            ...rule,
            blocks: [...rule.blocks, newBlock(blockId, kind, x, y)],
            arrows: [
                ...rule.arrows,
                {
                    id: blockId - 1,
                    fromBlockId: null,
                    exit: 'start',
                    toBlockId: blockId,
                },
            ],
        }),
        blockId,
    };
}

/**
 * A new rule, last under its trigger. With a kind it starts with that block, which is picked, to fill in. Without one
 * (a new question) its row in the trigger panel is picked, to type the question first.
 */
export function addRule(
    rules: Rule[],
    trigger: Trigger,
    key: string,
    kind: AddableKind | null,
): EditResult {
    const rule: Rule = {
        id: nextId(rules),
        key,
        trigger,
        question: null,
        position: Math.max(0, ...rules.map((other) => other.position)) + 1,
        isLocked: false,
        line: null,
        blocks: [],
        arrows: [],
        source: null,
        sourceDescription: null,
    };

    if (kind === null) {
        return {
            rules: withRoomForAlways([...rules, rule]),
            picked: { type: 'trigger', trigger, ruleKey: key },
        };
    }

    const added = withFirstBlock([...rules, rule], rule, kind);

    return {
        rules: withRoomForAlways(added.rules),
        picked: { type: 'block', blockId: added.blockId },
    };
}

/**
 * Step, If or Merge after the picked block, in its rule, on its first free exit; or as the first block of the picked
 * rule.
 */
export function addAfter(
    rules: Rule[],
    picked: Picked | null,
    kind: AddableKind,
): EditResult {
    const refusal = addAfterRefusal(rules, picked);

    if (refusal !== null || picked === null || picked.type === 'arrow') {
        return { refusal: refusal ?? 'Pick a block first' };
    }

    if (picked.type === 'trigger') {
        const rule = rules.find(
            (candidate) => candidate.key === picked.ruleKey,
        )!;
        const added = withFirstBlock(rules, rule, kind);

        return {
            rules: withRoomForAlways(added.rules),
            picked: { type: 'block', blockId: added.blockId },
        };
    }

    const rule = ruleOf(rules, picked.blockId)!;
    const from = rule.blocks.find((block) => block.id === picked.blockId)!;
    const exit = freeExits(rule, from)[0];
    const exitIndex = from.exits.indexOf(exit);
    const blockId = nextId(rules);

    return {
        rules: replaceRule(rules, {
            ...rule,
            blocks: [
                ...rule.blocks,
                newBlock(
                    blockId,
                    kind,
                    from.x + STEP_X,
                    from.y + exitIndex * ROW,
                ),
            ],
            arrows: [
                ...rule.arrows,
                {
                    id: blockId - 1,
                    fromBlockId: from.id,
                    exit,
                    toBlockId: blockId,
                },
            ],
        }),
        picked: { type: 'block', blockId },
    };
}

/**
 * Draws an arrow from a block's exit or a rule's question to a block of the same rule, or from a trigger to the block
 * that becomes the first one of its own rule. An arrow already on that exit moves, and so does the rule's arrow from its trigger. A block takes one arrow in: a second arrow joins the Merge in front of it, or a Merge is added there.
 */
export function connect(
    rules: Rule[],
    start: ArrowStart,
    toBlockId: number,
): EditResult {
    const fromBlockId = 'blockId' in start ? start.blockId : null;
    const exit = 'blockId' in start ? start.exit : 'start';
    const rule =
        'blockId' in start
            ? ruleOf(rules, start.blockId)
            : 'ruleKey' in start
              ? rules.find((candidate) => candidate.key === start.ruleKey)
              : ruleOf(rules, toBlockId);
    const to = rule?.blocks.find((block) => block.id === toBlockId);

    if (!rule) {
        return { refusal: 'That block is no longer on the canvas.' };
    }

    if (!to) {
        return {
            refusal:
                'Arrows stay inside one rule. Add the block to this rule instead.',
        };
    }

    if ('trigger' in start && rule.trigger !== start.trigger) {
        const own = triggerLabels[rule.trigger as Trigger];

        return {
            refusal: `"${to.name}" is in a rule of ${own}. Draw its arrow from ${rule.trigger === 'when' ? 'its question' : own}.`,
        };
    }

    if (fromBlockId === null && startArrow(rule)?.toBlockId === to.id) {
        return { rules };
    }

    if (fromBlockId === to.id) {
        return { refusal: 'A block cannot point to itself.' };
    }

    const arrows = rule.arrows.filter(
        (arrow) => !(arrow.fromBlockId === fromBlockId && arrow.exit === exit),
    );
    const incoming = arrows.find((arrow) => arrow.toBlockId === to.id);
    const id = nextId(rules);

    if (!incoming || to.kind === 'merge') {
        return {
            rules: replaceRule(rules, {
                ...rule,
                arrows: [
                    ...arrows,
                    { id, fromBlockId, exit, toBlockId: to.id },
                ],
            }),
        };
    }

    const before = rule.blocks.find(
        (block) => block.id === incoming.fromBlockId,
    );

    if (before?.kind === 'merge') {
        return {
            rules: replaceRule(rules, {
                ...rule,
                arrows: [
                    ...arrows,
                    { id, fromBlockId, exit, toBlockId: before.id },
                ],
            }),
        };
    }

    const mergeId = id;
    const merge = newBlock(mergeId, 'merge', to.x - STEP_X / 2, to.y - ROW / 2);

    return {
        rules: replaceRule(rules, {
            ...rule,
            blocks: [...rule.blocks, merge],
            arrows: [
                ...arrows.map((arrow) =>
                    arrow.id === incoming.id
                        ? { ...arrow, toBlockId: mergeId }
                        : arrow,
                ),
                {
                    id: mergeId - 1,
                    fromBlockId,
                    exit,
                    toBlockId: mergeId,
                },
                {
                    id: mergeId - 2,
                    fromBlockId: mergeId,
                    exit: 'next',
                    toBlockId: to.id,
                },
            ],
        }),
        notice: 'Added a Merge, because a block takes one arrow in.',
    };
}

/**
 * The rule that goes with this block: it is the rule's only block and there is no question to keep. Null when the rule
 * stays.
 */
export function ruleDeletedWith(rules: Rule[], blockId: number): Rule | null {
    const rule = ruleOf(rules, blockId);

    return rule?.blocks.length === 1 &&
        (rule.trigger === 'always' || !rule.question?.trim())
        ? rule
        : null;
}

/** Removes a block, with the arrows into and out of it. Its rule stays; see `ruleDeletedWith`. */
export function deleteBlock(rules: Rule[], blockId: number): Rule[] {
    const rule = ruleOf(rules, blockId);

    if (!rule) {
        return rules;
    }

    return withRoomForAlways(
        replaceRule(rules, {
            ...rule,
            blocks: rule.blocks.filter((block) => block.id !== blockId),
            arrows: rule.arrows.filter(
                (arrow) =>
                    arrow.fromBlockId !== blockId &&
                    arrow.toBlockId !== blockId,
            ),
        }),
    );
}

/** Removes a whole rule with its blocks. */
export function deleteRule(rules: Rule[], key: string): Rule[] {
    return rules.filter((rule) => rule.key !== key);
}

export function deleteArrow(rules: Rule[], arrowId: number): Rule[] {
    return rules.map((rule) =>
        rule.arrows.some((arrow) => arrow.id === arrowId)
            ? {
                  ...rule,
                  arrows: rule.arrows.filter((arrow) => arrow.id !== arrowId),
              }
            : rule,
    );
}

/** The exit an arrow moves to when its block's tool changes: Found and Next stand for each other. */
const matchingExit: Record<string, string> = { found: 'next', next: 'found' };

/**
 * Picks the tool of a TOOL block. Its exits become the tool's; an arrow on an exit the tool still has stays, Found and
 * Next swap, and any other arrow is removed, with a notice that says so. A block still named after its old tool (or
 * "New tool") takes the new tool's name. See docs/35-ai-assistant/07-ai-templates.md#tool-block.
 */
export function changeTool(
    rules: Rule[],
    blockId: number,
    tool: Tool,
    tools: Tool[],
): EditResult {
    const rule = ruleOf(rules, blockId);
    const block = rule?.blocks.find((candidate) => candidate.id === blockId);

    if (!rule || !block) {
        return { refusal: 'That block is no longer on the canvas.' };
    }

    const oldLabel = tools.find((option) => option.value === block.tool)?.label;
    const removed: string[] = [];
    const arrows = rule.arrows.flatMap((arrow) => {
        if (arrow.fromBlockId !== blockId || tool.exits.includes(arrow.exit)) {
            return [arrow];
        }

        const moved = matchingExit[arrow.exit];

        if (moved && tool.exits.includes(moved)) {
            return [{ ...arrow, exit: moved }];
        }

        removed.push(exitLabels[arrow.exit] ?? arrow.exit);

        return [];
    });
    const name =
        block.name === 'New tool' || block.name === oldLabel
            ? tool.label
            : block.name;

    return {
        rules: replaceRule(rules, {
            ...rule,
            blocks: rule.blocks.map((candidate) =>
                candidate.id === blockId
                    ? {
                          ...candidate,
                          tool: tool.value,
                          exits: tool.exits,
                          name,
                      }
                    : candidate,
            ),
            arrows,
        }),
        notice:
            removed.length === 0
                ? undefined
                : `Removed the ${removed.join(' and ')} arrow, because ${tool.label} has ${tool.exits.length === 1 ? 'one exit' : `no ${removed.join(' or ')} exit`}.`,
    };
}

/** What a refused edit of a frozen rule says. */
export const frozenRefusalText =
    'From template rules can only be changed on the template.';

/**
 * Why an edit may not touch these blocks, arrows or rules: one of them is in a frozen rule (a From template rule on a
 * property), which changes only on its template. Null when the edit may go ahead.
 */
export function frozenRefusal(
    rules: Rule[],
    isFrozen: (rule: Rule) => boolean,
    touches: {
        blockIds?: number[];
        arrowIds?: number[];
        ruleKeys?: (string | null)[];
    },
): string | null {
    const touched = rules.filter(
        (rule) =>
            (touches.ruleKeys ?? []).includes(rule.key) ||
            rule.blocks.some((block) =>
                (touches.blockIds ?? []).includes(block.id),
            ) ||
            rule.arrows.some((arrow) =>
                (touches.arrowIds ?? []).includes(arrow.id),
            ),
    );

    return touched.some(isFrozen) ? frozenRefusalText : null;
}

/** The rules a save sends: every rule that is not frozen. */
export function editableRules(
    rules: Rule[],
    isFrozen: (rule: Rule) => boolean,
): Rule[] {
    return rules.filter((rule) => !isFrozen(rule));
}
