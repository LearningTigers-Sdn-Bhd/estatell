type Rule = App.Data.AiAssistant.AiRuleCanvasData;

export type Trigger = App.Enums.AiRuleTrigger;

/** The two triggers, in prompt order. */
export const triggers: Trigger[] = ['always', 'when'];

export const triggerLabels: Record<Trigger, string> = {
    always: 'Always',
    when: 'When',
};

/** Where the first block of a new rule sits. */
export const FIRST_BLOCK_X = 320;

/** The left edge of the trigger boxes: far enough from the first blocks for the arrows to curve. */
export const TRIGGER_X = -200;

/** Matches the box's `h-18`. */
export const TRIGGER_HEIGHT = 72;

/** From the top of a block to its middle, where its arrow comes in. */
const BLOCK_MIDDLE = 50;

/** The least distance between the middles of the two boxes, so they never touch. */
const BETWEEN_TRIGGERS = 160;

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

/** The middle of the trigger's first blocks, or null when it has none. */
function middleOfRules(rules: Rule[], trigger: Trigger): number | null {
    const tops = rulesOf(rules, trigger).flatMap(
        (rule) => firstBlock(rule)?.y ?? [],
    );

    return tops.length === 0
        ? null
        : (Math.min(...tops) + Math.max(...tops)) / 2 + BLOCK_MIDDLE;
}

/**
 * The middle of each trigger box, from top to bottom: level with the middle of its rules. WHEN moves down when it would
 * touch ALWAYS, and sits under it while it has no rules.
 */
export function triggerMiddles(rules: Rule[]): Record<Trigger, number> {
    const always = middleOfRules(rules, 'always');
    const when = middleOfRules(rules, 'when');
    const alwaysMiddle =
        always ?? (when === null ? BLOCK_MIDDLE : when - BETWEEN_TRIGGERS);
    const whenMiddle = when ?? alwaysMiddle + BETWEEN_TRIGGERS;

    return {
        always: alwaysMiddle,
        when:
            Math.abs(whenMiddle - alwaysMiddle) < BETWEEN_TRIGGERS
                ? alwaysMiddle + BETWEEN_TRIGGERS
                : whenMiddle,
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
