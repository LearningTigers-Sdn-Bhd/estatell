type Rule = App.Data.AiAssistant.AiRuleCanvasData;

/** One rule as the save and the line preview take it: blocks by `ref` and arrows between refs. */
export type AiRulePayload = {
    key: string;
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
    arrows: { from: string; exit: string; to: string }[];
};

/** The rule on screen in the shape the server takes. Saved block ids become refs, so NEED lines are kept. */
export function toRulePayload(rule: Rule): AiRulePayload {
    return {
        key: rule.key,
        is_locked: rule.isLocked,
        blocks: rule.blocks.map((block) => ({
            ref: String(block.id),
            kind: block.kind,
            name: block.name,
            wording: block.wording,
            tool: block.tool,
            x: Math.round(block.x),
            y: Math.round(block.y),
        })),
        arrows: rule.arrows.map((arrow) => ({
            from: String(arrow.fromBlockId),
            exit: arrow.exit,
            to: String(arrow.toBlockId),
        })),
    };
}
