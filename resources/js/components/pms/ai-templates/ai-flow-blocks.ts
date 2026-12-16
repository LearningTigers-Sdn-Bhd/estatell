/**
 * What the canvas knows about each block kind: the exits of a new block. A saved block's exits come from the server
 * (a TOOL's from its tool). See docs/35-ai-assistant/07-ai-templates.md#blocks.
 */
export const blockExits = new Map<string, string[]>([
    ['if', ['yes', 'else']],
    ['step', ['next']],
    ['need', ['next']],
    ['merge', ['next']],
    ['tool', ['found', 'none']],
]);

export const exitLabels: Record<string, string> = {
    yes: 'Yes',
    else: 'Else',
    found: 'Found',
    none: 'None',
};

/** The exits to draw on a block: its own, plus any its saved arrows use. */
export function exitsFor(ownExits: string[], usedExits: string[]): string[] {
    return [
        ...ownExits,
        ...usedExits.filter((exit) => !ownExits.includes(exit)),
    ];
}
