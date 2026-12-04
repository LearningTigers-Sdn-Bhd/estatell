/**
 * Rules of the staff area rail and its flyout, kept apart from the components so they are tested without a browser.
 * See docs/design-system/09-app-shell.md.
 */

export type RailItemState = 'current' | 'open' | 'idle';

/**
 * An open flyout marks its own area. With no flyout open, the area of the current page is marked.
 */
export function railItemState(
    key: string,
    openKey: string | null,
    activeKey: string | null | undefined,
): RailItemState {
    if (key === openKey) {
        return 'open';
    }

    return openKey === null && key === activeKey ? 'current' : 'idle';
}

/**
 * The page an area opens straight away, without a flyout: only when the area has one in-shell page and nothing else
 * (Activity log). Null means the rail opens the area's menu.
 */
export function onePageHref(
    context: Pick<App.Data.Navigation.NavContextData, 'groups'>,
): string | null {
    const items = context.groups.flatMap((group) => group.items);

    if (items.length !== 1 || items[0].external || items[0].action !== null) {
        return null;
    }

    return items[0].href;
}

/**
 * A press on the rail while a flyout is open belongs to the rail (switch area or close), not to the flyout's
 * outside-press dismissal, which would close and then reopen it.
 */
export function isRailPress(
    reason: string,
    target: EventTarget | null,
    rail: Pick<HTMLElement, 'contains'> | null,
): boolean {
    return (
        reason === 'outside-press' &&
        rail !== null &&
        target !== null &&
        rail.contains(target as Node)
    );
}
