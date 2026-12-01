import { useCallback, useEffect, useState } from 'react';

const STORAGE_KEY = 'activity-calendar.hidden';

/**
 * The hidden ids that still name an activity on the list. An id of a deleted or moved activity is dropped, so it never
 * counts as hidden. A list that would hide every activity hides none, so the calendar is never blank by choice.
 */
export function knownHidden(activityIds: number[], hidden: number[]): number[] {
    const known = hidden.filter((id) => activityIds.includes(id));

    return known.length === activityIds.length ? [] : known;
}

/**
 * The hidden ids after showing or hiding some activities, or null when the change would hide every activity. Only
 * hidden ids are kept, so an activity added later shows.
 */
export function hiddenAfter(
    activityIds: number[],
    hidden: number[],
    changed: number[],
    show: boolean,
): number[] | null {
    const next = show
        ? hidden.filter((id) => !changed.includes(id))
        : [...new Set([...hidden, ...changed])];

    return activityIds.every((id) => next.includes(id)) ? null : next;
}

/** Whether an activity name matches the picker's search: every word, in any order, ignoring case. */
export function matchesSearch(name: string, search: string): boolean {
    const words = search.toLowerCase().split(/\s+/).filter(Boolean);
    const haystack = name.toLowerCase();

    return words.every((word) => haystack.includes(word));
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
