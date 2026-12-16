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

/** Where the question blocks sit, between WHEN and the first blocks. */
const QUESTION_X = 40;

/** How far apart blocks sit from top to bottom. */
export const ROW = 120;

/** Closer than this to a block, another one would cover it. */
const BLOCK_WIDTH = 280;
const BLOCK_HEIGHT = 110;

/** The left edge of the trigger boxes: far enough from the question blocks for the arrows to curve. */
export const TRIGGER_X = -240;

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

type Spot = { x: number; y: number };

/** Where a rule's question sits: level with its first block, and further left when that block is moved left. */
export function questionSpot(beside: Spot): Spot {
    return {
        x: Math.min(QUESTION_X, beside.x - (FIRST_BLOCK_X - QUESTION_X)),
        y: beside.y,
    };
}

/**
 * Where the dashed boxes sit: one per trigger, where its next rule starts, and one per rule without a first block, so
 * that rule stays on the canvas. They take the rows under the trigger's own blocks, and WHEN comes under ALWAYS, so WHEN
 * has its own place before it has a rule. When a block is already in a row, the box goes under every block.
 */
export function addSpots(
    rules: Rule[],
): Record<Trigger, Spot> & { steps: Record<string, Spot> } {
    const all = rules.flatMap((rule) => rule.blocks);
    const always = blocksOf(rules, 'always');
    const when = blocksOf(rules, 'when');
    const steps: Record<string, Spot> = {};
    const spot = (y: number): Spot => ({
        x: FIRST_BLOCK_X,
        y: covers(all, y) ? Math.max(rowUnder(all), y) : y,
    });
    /** Gives each rule without a first block a row, from `y` down, and returns the row after them. */
    const place = (trigger: Trigger, y: number): Spot => {
        let next = spot(y);

        for (const rule of rulesOf(rules, trigger)) {
            if (!firstBlock(rule)) {
                steps[rule.key] = next;
                next = spot(next.y + ROW);
            }
        }

        return next;
    };

    const alwaysSpot = place(
        'always',
        always.length > 0
            ? rowUnder(always)
            : when.length > 0
              ? Math.min(...when.map((block) => block.y)) - ROW
              : ROW,
    );
    const whenSpot = place(
        'when',
        Math.max(when.length > 0 ? rowUnder(when) : 0, alwaysSpot.y + ROW),
    );

    return { always: alwaysSpot, when: questionSpot(whenSpot), steps };
}

/**
 * Moves the WHEN rules down when they are in the rows the dashed boxes of ALWAYS need, so the two groups never mix.
 */
export function withRoomForAlways(rules: Rule[]): Rule[] {
    const always = blocksOf(rules, 'always');
    const when = blocksOf(rules, 'when');

    if (always.length === 0 || when.length === 0) {
        return rules;
    }

    const boxes =
        rulesOf(rules, 'always').filter((rule) => !firstBlock(rule)).length + 1;
    const rows = Array.from(
        { length: boxes },
        (_, index) => rowUnder(always) + index * ROW,
    );
    let down = 0;

    while (rows.some((y) => covers(when, y - down))) {
        down += ROW;
    }

    return down === 0
        ? rules
        : rules.map((rule) =>
              rule.trigger === 'when'
                  ? {
                        ...rule,
                        blocks: rule.blocks.map((block) => ({
                            ...block,
                            y: block.y + down,
                        })),
                    }
                  : rule,
          );
}

/** The middle of each trigger box: level with the middle of its first blocks and its dashed boxes. */
export function triggerMiddles(rules: Rule[]): Record<Trigger, number> {
    const spots = addSpots(rules);
    const middle = (trigger: Trigger) => {
        const tops = [
            spots[trigger].y,
            ...rulesOf(rules, trigger).map(
                (rule) => firstBlock(rule)?.y ?? spots.steps[rule.key].y,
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
