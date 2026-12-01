import { useCallback, useEffect, useState } from 'react';

const STORAGE_KEY = 'activity-calendar.hidden';

/**
 * The hidden ids that still name an activity on the list. An id of a deleted or moved activity is dropped, so it never
 * counts as hidden.
 */
export function knownHidden(activityIds: string[], hidden: number[]): number[] {
    return hidden.filter((id) => activityIds.includes(String(id)));
}

/** The chips of the filter: every activity that is not hidden. */
export function shownActivities(
    activityIds: string[],
    hidden: number[],
): string[] {
    return activityIds.filter((id) => !hidden.includes(Number(id)));
}

/**
 * The hidden ids after the chips change. No chip left means show all, as on the report filters, so the calendar is never
 * blank by accident. Only hidden ids are kept, so an activity added later shows.
 */
export function hiddenAfter(activityIds: string[], shown: string[]): number[] {
    if (shown.length === 0) {
        return [];
    }

    return activityIds.filter((id) => !shown.includes(id)).map(Number);
}

function stored(): number[] {
    try {
        const value: unknown = JSON.parse(
            window.localStorage.getItem(STORAGE_KEY) ?? '[]',
        );

        return Array.isArray(value)
            ? value.filter((id): id is number => Number.isInteger(id))
            : [];
    } catch {
        return [];
    }
}

/**
 * The activities hidden on the Activity Calendar, remembered in this browser and never sent to the server. The first
 * render hides nothing, the same as the server render, and the stored list is read right after mounting, so hydration
 * never mismatches. Facility ids are unique across properties, so one list serves every property.
 * See docs/33-facilities/07-activities.md#activity-filter.
 */
export function useHiddenActivities(): [number[], (hidden: number[]) => void] {
    const [hidden, setHidden] = useState<number[]>([]);

    useEffect(() => {
        setHidden(stored());
    }, []);

    const change = useCallback((next: number[]) => {
        setHidden(next);

        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
        } catch {
            // Browser storage can be blocked. The filter still holds until the page reloads.
        }
    }, []);

    return [hidden, change];
}
