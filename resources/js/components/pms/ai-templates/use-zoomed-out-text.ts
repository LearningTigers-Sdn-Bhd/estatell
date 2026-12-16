import { useViewportStore } from '@xyflow/react';

/** Below this zoom the normal text is too small to read. */
const ZOOMED_OUT = 0.6;

/** How large a name stays on screen while the canvas zooms out, in px. */
const SIZE_ON_SCREEN = 12;

/** A larger name no longer fits in a block. Below about 43% zoom the names shrink with the canvas. */
const LARGEST = 28;

/**
 * The text size of a block's name while the canvas is zoomed out, or null at a normal zoom. Whole pixels, so the blocks
 * do not draw again on every step of a zoom. See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
export function useZoomedOutText(): number | null {
    return useViewportStore((state) => zoomedOutText(state.transform[2]));
}

export function zoomedOutText(zoom: number): number | null {
    return zoom < ZOOMED_OUT
        ? Math.min(Math.round(SIZE_ON_SCREEN / zoom), LARGEST)
        : null;
}
