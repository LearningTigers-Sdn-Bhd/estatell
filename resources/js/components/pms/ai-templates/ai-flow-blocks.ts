/**
 * What the canvas knows about each block kind: its exits and whether it is drawn yet. NEED, TOOL and Chat channel are
 * drawn by later commits; until then they show as a grey box. See docs/35-ai-assistant/07-ai-templates.md#blocks.
 */
export const blockExits = new Map<string, string[]>([
    ['always', ['next']],
    ['when', ['next']],
    ['if', ['yes', 'else']],
    ['step', ['next']],
    ['merge', ['next']],
]);

/**
 * The start box the canvas draws for each rule's trigger, so nothing points into it. It lives only in the browser: the
 * server stores the trigger on the rule (see ai-rule-payload.ts). The next commit replaces it with the two triggers.
 */
export const startKinds = ['always', 'when'];

export const exitLabels: Record<string, string> = {
    yes: 'Yes',
    else: 'Else',
};

/** Whether this commit draws the kind; the rest show "Shown in a later step". */
export function isDrawnKind(kind: string): boolean {
    return blockExits.has(kind);
}

/** The exits to draw on a block: its kind's own, plus any its saved arrows use. */
export function exitsFor(kind: string, usedExits: string[]): string[] {
    const own = blockExits.get(kind) ?? [];

    return [...own, ...usedExits.filter((exit) => !own.includes(exit))];
}
