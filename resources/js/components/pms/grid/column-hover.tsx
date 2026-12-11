import { useState, useSyncExternalStore } from 'react';

/** The date under the pointer, kept outside React state so a move over the cells does not render the grid. */
export type ColumnHover = {
    get: () => string | null;
    set: (date: string | null) => void;
    subscribe: (run: () => void) => () => void;
};

export function createColumnHover(): ColumnHover {
    let current: string | null = null;
    const listeners = new Set<() => void>();

    return {
        get: () => current,
        set: (date) => {
            if (date === current) {
                return;
            }

            current = date;
            listeners.forEach((run) => run());
        },
        subscribe: (run) => {
            listeners.add(run);

            return () => listeners.delete(run);
        },
    };
}

/** One hover store for the life of a grid. */
export function useColumnHover(): ColumnHover {
    const [hover] = useState(createColumnHover);

    return hover;
}

/**
 * The tint of the date column under the pointer: one strip behind the cells, the only part that renders when the
 * pointer moves to another date.
 */
export function ColumnHoverStrip({
    hover,
    dates,
    labelWidth,
    columnWidth,
    top,
    height,
}: {
    hover: ColumnHover;
    dates: string[];
    labelWidth: number;
    columnWidth: number;
    top: number;
    height: number;
}) {
    const date = useSyncExternalStore(hover.subscribe, hover.get, () => null);
    const index = date === null ? -1 : dates.indexOf(date);

    if (index < 0) {
        return null;
    }

    return (
        <div
            aria-hidden
            className="pointer-events-none absolute bg-grid-hover"
            style={{
                top,
                height,
                left: labelWidth + index * columnWidth,
                width: columnWidth,
            }}
        />
    );
}
