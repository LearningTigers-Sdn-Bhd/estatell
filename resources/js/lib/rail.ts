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
 * A link click that Inertia turns into a visit in this tab: a plain left click. A click with a modifier key or another
 * button opens the page elsewhere, so the rail keeps its highlight.
 */
export function opensInPlace(
    event: Pick<
        MouseEvent,
        | 'button'
        | 'altKey'
        | 'ctrlKey'
        | 'metaKey'
        | 'shiftKey'
        | 'defaultPrevented'
    >,
): boolean {
    return (
        event.button === 0 &&
        !event.altKey &&
        !event.ctrlKey &&
        !event.metaKey &&
        !event.shiftKey &&
        !event.defaultPrevented
    );
}

/**
 * The Run Night Audit item from any area's menu, or null when the user may not run it (or the property is not live).
 * The rail shows it at its foot.
 */
export function nightAuditItem(
    contexts: Pick<App.Data.Navigation.NavContextData, 'groups'>[],
): App.Data.Navigation.NavItemData | null {
    return (
        contexts
            .flatMap((context) => context.groups)
            .flatMap((group) => group.items)
            .find((item) => item.action === 'night-audit') ?? null
    );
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
