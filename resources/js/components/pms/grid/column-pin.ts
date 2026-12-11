/**
 * How far to scroll so a night is the first one in view. A pinned label column covers the left of the grid, so the
 * night starts after it; an unpinned one scrolls away with the nights.
 */
export function nightScrollLeft(
    index: number,
    columnWidth: number,
    labelWidth: number,
    pinned: boolean,
): number {
    return index * columnWidth + (pinned ? 0 : labelWidth);
}

/**
 * The scroll position after the label column is pinned or unpinned, so the first night in view stays the same:
 * unpinning scrolls the names away at once, and pinning brings them back.
 */
export function scrollLeftAfterPin(
    scrollLeft: number,
    labelWidth: number,
    pinned: boolean,
): number {
    return Math.max(0, scrollLeft + (pinned ? -labelWidth : labelWidth));
}
