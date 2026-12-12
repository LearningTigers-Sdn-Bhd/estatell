/** How long a single click waits for a second click before it runs. */
export const DOUBLE_CLICK_MS = 250;

export type ClickOrDoubleClick = {
    /** Runs `action` after the wait, unless a double click comes first. */
    click: (action: () => void) => void;
    /** Drops the waiting click and runs `action` at once. */
    doubleClick: (action: () => void) => void;
    /** Drops the waiting click. */
    cancel: () => void;
};

/**
 * Tells a single click from a double click on the same target. A double click fires two clicks first, so each click
 * waits `waitMs`; the double click drops the waiting one and runs its own action instead.
 */
export function clickOrDoubleClick(
    waitMs: number = DOUBLE_CLICK_MS,
): ClickOrDoubleClick {
    let waiting: ReturnType<typeof setTimeout> | null = null;

    const cancel = () => {
        if (waiting !== null) {
            clearTimeout(waiting);
            waiting = null;
        }
    };

    return {
        click: (action) => {
            cancel();
            waiting = setTimeout(() => {
                waiting = null;
                action();
            }, waitMs);
        },
        doubleClick: (action) => {
            cancel();
            action();
        },
        cancel,
    };
}
