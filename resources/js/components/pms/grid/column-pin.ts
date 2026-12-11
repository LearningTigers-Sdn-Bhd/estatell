/** The width of the pin button's cell in the date header, in pixels. It stays in view with the labels scrolled away. */
export const PIN_WIDTH = 32;

/**
 * How far to scroll so a night is the first one in view: right after the label column when it is pinned, or after the
 * pin button's cell when the labels scroll away.
 */
export function nightScrollLeft(
    index: number,
    columnWidth: number,
    labelWidth: number,
    pinned: boolean,
): number {
    return index * columnWidth + (pinned ? 0 : labelWidth - PIN_WIDTH);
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
    const hidden = labelWidth - PIN_WIDTH;

    return Math.max(0, scrollLeft + (pinned ? -hidden : hidden));
}
