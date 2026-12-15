/**
 * What the canvas knows about each block kind: its exits and whether it is drawn yet. NEED, TOOL and Chat channel are
 * drawn by later commits; until then they show as a grey box. See docs/35-ai-assistant/07-ai-templates.md#blocks.
 */
export const blockExits = new Map<string, string[]>([
    ['always', []],
    ['when', ['next']],
    ['if', ['yes', 'else']],
    ['then', ['next']],
    ['merge', ['next']],
]);

/** The kinds that start a rule, so nothing points into them. */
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
