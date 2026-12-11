import { useCallback, useState } from 'react';

const key = (grid: string) => `estatell:grid-pinned:${grid}`;

function read(grid: string): boolean {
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
    grid: 'timeline' | 'rate-calendar',
): [boolean, (pinned: boolean) => void] {
    const [pinned, setPinned] = useState(() => read(grid));

    const change = useCallback(
        (next: boolean) => {
            setPinned(next);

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
