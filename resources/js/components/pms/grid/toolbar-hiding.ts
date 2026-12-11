/** Where the grid is scrolled to, as the scroll box reports it. */
export type ScrollPosition = {
    top: number;
    left: number;
    /** The height of the box, and of everything in it. */
    height: number;
    contentHeight: number;
};

/** What the toolbar remembers between scrolls. `turn` is where the current direction of scrolling began. */
export type HidingState = ScrollPosition & { hidden: boolean; turn: number };

/** How far down hides the toolbar, and how little up brings it back. */
const HIDE_AFTER = 48;
const SHOW_AFTER = 12;
/** This close to the first row the toolbar always shows. */
const TOP = 8;

/**
 * Whether the toolbar hides after a scroll: down hides it, slightly up shows it. A scroll that is mostly sideways does
 * not count. Hiding gives the toolbar's height to the box, which can move the rows by itself, so a scroll where the box
 * changed height does not count either. A grid that could hardly scroll without the toolbar keeps it, because then
 * nothing could bring it back.
 */
export function nextHiding(
    state: HidingState,
    at: ScrollPosition,
    heightAbove: number,
): HidingState {
    const range = Math.max(0, at.contentHeight - at.height);
    const top = Math.min(Math.max(0, at.top), range);
    const moved = top - state.top;
    const next = { ...at, top, hidden: state.hidden };

    if (top <= TOP) {
        return { ...next, hidden: false, turn: top };
    }

    if (at.height !== state.height) {
        return { ...next, turn: top };
    }

    if (Math.abs(at.left - state.left) > Math.abs(moved)) {
        return { ...next, turn: state.turn + moved };
    }

    const turned = moved * (state.top - state.turn) < 0;
    const turn = turned ? state.top : state.turn;

    if (state.hidden) {
        return { ...next, turn, hidden: turn - top < SHOW_AFTER };
    }

    return {
        ...next,
        turn,
        hidden:
            top - turn >= HIDE_AFTER && range - heightAbove > TOP + SHOW_AFTER,
    };
}
