type Rule = App.Data.AiAssistant.AiRuleCanvasData;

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
        /** A NEED block's own details; null for the other kinds. */
        needs: string[] | null;
        x: number;
        y: number;
    }[];
    /** The arrow from the rule's trigger has no `from`. */
    arrows: { from: string | null; exit: string; to: string }[];
};

/** The rule on screen in the shape the server takes. Saved block ids become refs. */
export function toRulePayload(rule: Rule): AiRulePayload {
    return {
        key: rule.key,
        trigger: rule.trigger,
        question: rule.trigger === 'when' ? rule.question : null,
        is_locked: rule.isLocked,
        blocks: rule.blocks.map((block) => ({
            ref: String(block.id),
            kind: block.kind,
            name: block.name,
            wording: block.wording,
            tool: block.tool,
            needs: block.kind === 'need' ? block.needs : null,
            x: Math.round(block.x),
            y: Math.round(block.y),
        })),
        arrows: rule.arrows.map((arrow) => ({
            from: arrow.fromBlockId === null ? null : String(arrow.fromBlockId),
            exit: arrow.exit,
            to: String(arrow.toBlockId),
        })),
    };
}
