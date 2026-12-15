import {
    blockExits,
    startKinds,
} from '@/components/pms/ai-templates/ai-flow-blocks';
import { startBlock } from '@/components/pms/ai-templates/ai-rule-payload';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;
type Block = App.Data.AiAssistant.AiRuleBlockCanvasData;

/** The kinds the ADD list offers now. NEED, TOOL and Chat channel come with their block commits. */
export const addableKinds = ['always', 'when', 'if', 'step', 'merge'] as const;

export type AddableKind = (typeof addableKinds)[number];

export const kindLabels = new Map<AddableKind, string>([
    ['always', 'Always'],
    ['when', 'When'],
    ['if', 'If'],
    ['step', 'Step'],
    ['merge', 'Merge'],
]);

/** A change to the rules, or the reason it was refused. `notice` says what else happened, such as an added Merge. */
export type EditResult =
    | { rules: Rule[]; pickedBlockId?: number; notice?: string }
    | { refusal: string };

/** How far a new block sits to the right of the block it follows. */
const STEP_X = 320;

/** How far apart blocks sit from top to bottom. */
const STEP_Y = 120;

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
        x,
        y,
    };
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
    return (blockExits.get(block.kind) ?? []).filter(
        (exit) =>
            !rule.arrows.some(
                (arrow) =>
                    arrow.fromBlockId === block.id && arrow.exit === exit,
            ),
    );
}

/** Why IF, Step or Merge cannot be added after the picked block, or null when they can. */
export function addAfterRefusal(
    rules: Rule[],
    pickedBlockId: number | null,
): string | null {
    const rule =
        pickedBlockId === null ? undefined : ruleOf(rules, pickedBlockId);
    const block = rule?.blocks.find(
        (candidate) => candidate.id === pickedBlockId,
    );

    if (!rule || !block) {
        return 'Pick a block first';
    }

    if (!blockExits.has(block.kind)) {
        return 'This block is edited in a later step';
    }

    if (freeExits(rule, block).length === 0) {
        return `"${block.name}" has no free exit`;
    }

    return null;
}

/**
 * ALWAYS or WHEN: a new rule, last under its trigger, under the lowest block. An Always rule comes with an empty Step to
 * type in; a When rule starts with its question.
 */
export function addRule(
    rules: Rule[],
    kind: 'always' | 'when',
    key: string,
): EditResult {
    const blocks = rules.flatMap((rule) => rule.blocks);
    const ruleId = nextId(rules);
    const startId = ruleId - 1;
    const stepId = ruleId - 2;
    const x = blocks.length === 0 ? 0 : Math.min(...blocks.map((b) => b.x));
    const y =
        blocks.length === 0 ? 0 : Math.max(...blocks.map((b) => b.y)) + STEP_Y;
    const start = startBlock(startId, kind, null, x, y);

    return {
        rules: [
            ...rules,
            {
                id: ruleId,
                key,
                trigger: kind,
                question: null,
                position:
                    Math.max(0, ...rules.map((rule) => rule.position)) + 1,
                isLocked: false,
                line: null,
                blocks:
                    kind === 'always'
                        ? [start, newBlock(stepId, 'step', x + STEP_X, y)]
                        : [start],
                arrows:
                    kind === 'always'
                        ? [
                              {
                                  id: ruleId - 3,
                                  fromBlockId: startId,
                                  exit: 'next',
                                  toBlockId: stepId,
                              },
                          ]
                        : [],
            },
        ],
        pickedBlockId: kind === 'always' ? stepId : startId,
    };
}

/** IF, Step or Merge after the picked block, in its rule, on its first free exit. */
export function addAfter(
    rules: Rule[],
    pickedBlockId: number | null,
    kind: 'if' | 'step' | 'merge',
): EditResult {
    const refusal = addAfterRefusal(rules, pickedBlockId);

    if (refusal !== null || pickedBlockId === null) {
        return { refusal: refusal ?? 'Pick a block first' };
    }

    const rule = ruleOf(rules, pickedBlockId)!;
    const from = rule.blocks.find((block) => block.id === pickedBlockId)!;
    const exit = freeExits(rule, from)[0];
    const exitIndex = (blockExits.get(from.kind) ?? []).indexOf(exit);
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
                    from.y + exitIndex * STEP_Y,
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
        pickedBlockId: blockId,
    };
}

/**
 * Draws an arrow from a block's exit to another block of the same rule. An arrow already on that exit moves. A block
 * takes one arrow in: a second arrow joins the Merge in front of it, or a Merge is added there.
 */
export function connect(
    rules: Rule[],
    fromBlockId: number,
    exit: string,
    toBlockId: number,
): EditResult {
    const rule = ruleOf(rules, fromBlockId);
    const from = rule?.blocks.find((block) => block.id === fromBlockId);
    const to = rule?.blocks.find((block) => block.id === toBlockId);

    if (!rule || !from) {
        return { refusal: 'That block is no longer on the canvas.' };
    }

    if (!to) {
        return {
            refusal:
                'Arrows stay inside one rule. Add the block to this rule instead.',
        };
    }

    if (from.id === to.id) {
        return { refusal: 'A block cannot point to itself.' };
    }

    if (startKinds.includes(to.kind)) {
        return {
            refusal: `"${to.name}" starts a rule, so no arrow can point to it.`,
        };
    }

    const arrows = rule.arrows.filter(
        (arrow) => !(arrow.fromBlockId === from.id && arrow.exit === exit),
    );
    const incoming = arrows.find((arrow) => arrow.toBlockId === to.id);
    const id = nextId(rules);

    if (!incoming || to.kind === 'merge') {
        return {
            rules: replaceRule(rules, {
                ...rule,
                arrows: [
                    ...arrows,
                    { id, fromBlockId: from.id, exit, toBlockId: to.id },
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
                    { id, fromBlockId: from.id, exit, toBlockId: before.id },
                ],
            }),
        };
    }

    const mergeId = id;
    const merge = newBlock(
        mergeId,
        'merge',
        to.x - STEP_X / 2,
        to.y - STEP_Y / 2,
    );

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
                    fromBlockId: from.id,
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

/** Removes a block that does not start its rule, with the arrows into and out of it. */
export function deleteBlock(rules: Rule[], blockId: number): Rule[] {
    const rule = ruleOf(rules, blockId);

    if (!rule) {
        return rules;
    }

    return replaceRule(rules, {
        ...rule,
        blocks: rule.blocks.filter((block) => block.id !== blockId),
        arrows: rule.arrows.filter(
            (arrow) =>
                arrow.fromBlockId !== blockId && arrow.toBlockId !== blockId,
        ),
    });
}

/** Removes a whole rule, which is what deleting its start box means. */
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
