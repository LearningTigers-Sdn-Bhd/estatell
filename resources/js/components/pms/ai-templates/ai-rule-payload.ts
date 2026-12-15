import { startKinds } from '@/components/pms/ai-templates/ai-flow-blocks';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;
type Block = App.Data.AiAssistant.AiRuleBlockCanvasData;

/** One rule as the save and the line preview take it: its trigger, blocks by `ref` and arrows between refs. */
export type AiRulePayload = {
    key: string;
    trigger: string;
    question: string | null;
    is_locked: boolean;
    blocks: {
        ref: string;
        kind: string;
        name: string;
        wording: string | null;
        tool: string | null;
        x: number;
        y: number;
    }[];
    arrows: { from: string | null; exit: string; to: string }[];
};

/** How far left of its rule's first block the start box sits. */
const START_X = 320;

/** Start boxes and their arrows get ids far below any other id, so they never clash with saved or new ones. */
const START_IDS = -1_000_000_000;

export function isStartBlock(block: Block): boolean {
    return startKinds.includes(block.kind);
}

/** A rule's start box, for a new rule or a saved one. */
export function startBlock(
    id: number,
    trigger: 'always' | 'when',
    question: string | null,
    x: number,
    y: number,
): Block {
    return {
        id,
        kind: trigger,
        kindLabel: trigger === 'always' ? 'Always' : 'When',
        name: trigger === 'always' ? 'Always' : 'When the guest',
        wording: trigger === 'always' ? null : question,
        tool: null,
        x,
        y,
    };
}

/** The rules as the server sends them, each with a start box for its trigger and an arrow to its first block. */
export function toCanvasRules(rules: Rule[]): Rule[] {
    return rules.map((rule) => {
        const startArrow = rule.arrows.find(
            (arrow) => arrow.fromBlockId === null,
        );
        const first = rule.blocks.find(
            (block) => block.id === startArrow?.toBlockId,
        );
        const startId = START_IDS - 2 * rule.id;
        const start = startBlock(
            startId,
            rule.trigger === 'when' ? 'when' : 'always',
            rule.question,
            first ? first.x - START_X : 0,
            first ? first.y : rule.position * 120,
        );

        return {
            ...rule,
            blocks: [...rule.blocks, start],
            arrows: rule.arrows.map((arrow) =>
                arrow.fromBlockId === null
                    ? { ...arrow, id: startId - 1, fromBlockId: startId }
                    : arrow,
            ),
        };
    });
}

/** The rule on screen in the shape the server takes. Saved block ids become refs, so NEED lines are kept. */
export function toRulePayload(rule: Rule): AiRulePayload {
    const start = rule.blocks.find(isStartBlock);
    const trigger = start?.kind ?? rule.trigger;

    return {
        key: rule.key,
        trigger,
        question:
            trigger === 'when' ? (start ? start.wording : rule.question) : null,
        is_locked: rule.isLocked,
        blocks: rule.blocks
            .filter((block) => !isStartBlock(block))
            .map((block) => ({
                ref: String(block.id),
                kind: block.kind,
                name: block.name,
                wording: block.wording,
                tool: block.tool,
                x: Math.round(block.x),
                y: Math.round(block.y),
            })),
        arrows: rule.arrows.map((arrow) =>
            arrow.fromBlockId === null || arrow.fromBlockId === start?.id
                ? { from: null, exit: 'start', to: String(arrow.toBlockId) }
                : {
                      from: String(arrow.fromBlockId),
                      exit: arrow.exit,
                      to: String(arrow.toBlockId),
                  },
        ),
    };
}
