type Rule = App.Data.AiAssistant.AiRuleCanvasData;

export type Trigger = App.Enums.AiRuleTrigger;

/** The two triggers, in prompt order. */
export const triggers: Trigger[] = ['always', 'when'];

export const triggerLabels: Record<Trigger, string> = {
    always: 'Always',
    when: 'When',
};

/** Where the first block of a new rule sits. */
const FIRST_BLOCK_X = 320;

/** How far apart blocks sit from top to bottom. */
export const ROW = 120;

/** Closer than this to a block, another one would cover it. */
const BLOCK_WIDTH = 280;
const BLOCK_HEIGHT = 110;

/** The left edge of the trigger boxes: far enough from the first blocks for the arrows to curve. */
export const TRIGGER_X = -200;

/** Matches the box's `h-18`. */
export const TRIGGER_HEIGHT = 72;

/** From the top of a block to its middle, where its arrow comes in: half of the block's `min-h-25`. */
const BLOCK_MIDDLE = 50;

/** The least distance between the middles of the two boxes, so they never touch. */
const BETWEEN_TRIGGERS = 112;

/** The rules of one trigger, in prompt order. */
export function rulesOf(rules: Rule[], trigger: Trigger): Rule[] {
    return rules.filter((rule) => rule.trigger === trigger);
}

/** The arrow from a rule's trigger to its first block. */
export function startArrow(rule: Rule) {
    return rule.arrows.find((arrow) => arrow.fromBlockId === null);
}

/** The block a rule's trigger points to. */
export function firstBlock(rule: Rule) {
    return rule.blocks.find(
        (block) => block.id === startArrow(rule)?.toBlockId,
    );
}

function blocksOf(rules: Rule[], trigger: Trigger) {
    return rulesOf(rules, trigger).flatMap((rule) => rule.blocks);
}

/** One row under the lowest of these blocks. */
function rowUnder(blocks: Rule['blocks']): number {
    return Math.max(...blocks.map((block) => block.y)) + ROW;
}

/** Whether one of these blocks covers the first column at this height. */
function covers(blocks: Rule['blocks'], y: number): boolean {
    return blocks.some(
        (block) =>
            Math.abs(block.x - FIRST_BLOCK_X) < BLOCK_WIDTH &&
            Math.abs(block.y - y) < BLOCK_HEIGHT,
    );
}

/**
 * Where each trigger's add box sits, which is where its next rule starts: one row under its own blocks, and WHEN under
 * the add box of ALWAYS, so WHEN has its own place before it has a rule. When a block is already there, under every block.
 */
export function addSpots(
    rules: Rule[],
): Record<Trigger, { x: number; y: number }> {
    const all = rules.flatMap((rule) => rule.blocks);
    const always = blocksOf(rules, 'always');
    const when = blocksOf(rules, 'when');
    const free = (y: number) => (covers(all, y) ? rowUnder(all) : y);

    const alwaysY = free(
        always.length > 0
            ? rowUnder(always)
            : when.length > 0
              ? Math.min(...when.map((block) => block.y)) - ROW
              : ROW,
    );
    const whenY = Math.max(
        free(when.length > 0 ? rowUnder(when) : alwaysY + ROW),
        alwaysY + ROW,
    );

    return {
        always: { x: FIRST_BLOCK_X, y: alwaysY },
        when: { x: FIRST_BLOCK_X, y: whenY },
    };
}

/** Moves the WHEN rules down one row when they are where the next ALWAYS rule goes, so the two groups never mix. */
export function withRoomForAlways(rules: Rule[]): Rule[] {
    const always = blocksOf(rules, 'always');

    if (
        always.length === 0 ||
        !covers(blocksOf(rules, 'when'), rowUnder(always))
    ) {
        return rules;
    }

    return rules.map((rule) =>
        rule.trigger === 'when'
            ? {
                  ...rule,
                  blocks: rule.blocks.map((block) => ({
                      ...block,
                      y: block.y + ROW,
                  })),
              }
            : rule,
    );
}

/** The middle of each trigger box: level with the middle of its first blocks and its add box. */
export function triggerMiddles(rules: Rule[]): Record<Trigger, number> {
    const spots = addSpots(rules);
    const middle = (trigger: Trigger) => {
        const tops = [
            spots[trigger].y,
            ...rulesOf(rules, trigger).flatMap(
                (rule) => firstBlock(rule)?.y ?? [],
            ),
        ];

        return (Math.min(...tops) + Math.max(...tops)) / 2 + BLOCK_MIDDLE;
    };
    const always = middle('always');
    const when = middle('when');

    return {
        always,
        when:
            Math.abs(when - always) < BETWEEN_TRIGGERS
                ? always + BETWEEN_TRIGGERS
                : when,
    };
}

/** What a rule is called on screen: the question of a When rule, or the name of an Always rule's first block. */
export function ruleLabel(rule: Rule): string {
    return (
        (rule.trigger === 'when'
            ? rule.question?.trim()
            : firstBlock(rule)?.name) || 'New rule'
    );
}
