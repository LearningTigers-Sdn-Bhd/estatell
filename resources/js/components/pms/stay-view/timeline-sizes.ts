import { labelWidthOn } from '@/components/pms/grid/label-width';
import type { ScreenSize } from '@/hooks/use-screen-size';

/**
 * The grid sizes: default for the property's own Timeline View, oneLine for its Compact layout (one-line labels and
 * bars, more rooms on screen), and compact to fit a month on screen (group mode).
 */
const SIZES = {
    default: {
        rowHeight: 48,
        labelWidth: 288,
        columnWidth: 88,
        groupHeight: 56,
    },
    oneLine: {
        rowHeight: 36,
        labelWidth: 224,
        columnWidth: 64,
        groupHeight: 36,
    },
    compact: {
        rowHeight: 36,
        labelWidth: 176,
        columnWidth: 44,
        groupHeight: 28,
    },
} as const;

export type TimelineDensity = keyof typeof SIZES;

/** The width of a night from which an occupancy row fits its bar and counts on one line. */
export const WIDE_NIGHT = SIZES.default.columnWidth;

/**
 * The density and sizes of a timeline on a screen. Under `lg` the property's timeline is always Compact, with a
 * narrower label column. Group mode keeps its own sizes.
 */
export function timelineSizes(density: TimelineDensity, screen: ScreenSize) {
    if (density === 'compact') {
        return { density, ...SIZES.compact };
    }

    const shown = screen === 'desktop' ? density : 'oneLine';

    return {
        density: shown,
        ...SIZES[shown],
        labelWidth: labelWidthOn(screen, SIZES[shown].labelWidth),
    };
}
