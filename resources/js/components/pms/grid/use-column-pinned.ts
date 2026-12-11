import { useCallback, useState } from 'react';

export type PinnedGrid = 'timeline' | 'rate-calendar';

const key = (grid: PinnedGrid) => `estatell:grid-pinned:${grid}`;

function read(grid: PinnedGrid | undefined): boolean {
    if (!grid) {
        return true;
    }

    try {
        return window.localStorage.getItem(key(grid)) !== 'false';
    } catch {
        return true;
    }
}

/**
 * Whether a date grid keeps its label column in view. Pinned by default, and each browser remembers it for each grid.
 * Storage can be blocked, so a failed read or write falls back to pinned for the visit.
 */
export function useColumnPinned(
    grid: PinnedGrid | undefined,
): [boolean, (pinned: boolean) => void] {
    const [pinned, setPinned] = useState(() => read(grid));

    const change = useCallback(
        (next: boolean) => {
            setPinned(next);

            if (!grid) {
                return;
            }

            try {
                window.localStorage.setItem(key(grid), String(next));
            } catch {
                // The choice lasts until the page closes.
            }
        },
        [grid],
    );

    return [pinned, change];
}
