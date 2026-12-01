/**
 * The pure logic of the activity and facility filter, shared by the Activity Calendar and the Facility bookings report.
 * See docs/33-facilities/07-activities.md#activity-filter.
 */

/**
 * The hidden ids that still name an activity on the list. An id of a deleted or moved activity is dropped, so it never
 * counts as hidden. A list that would hide every one hides none, so the view is never blank by choice.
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

/** Whether a name matches the picker's search: every word, in any order, ignoring case. */
export function matchesSearch(name: string, search: string): boolean {
    const words = search.toLowerCase().split(/\s+/).filter(Boolean);
    const haystack = name.toLowerCase();

    return words.every((word) => haystack.includes(word));
}

/**
 * The hidden ids of a filter whose URL holds the picked ids (the Facility bookings report): every other id, or none when
 * nothing is picked. Picked ids that are not on the list are dropped.
 */
export function hiddenFromPicked(ids: number[], picked: number[]): number[] {
    const known = picked.filter((id) => ids.includes(id));

    return known.length === 0 ? [] : ids.filter((id) => !known.includes(id));
}

/** The picked ids for the URL: every id that is not hidden, or none (all) when nothing is hidden. */
export function pickedFromHidden(ids: number[], hidden: number[]): number[] {
    return hidden.length === 0 ? [] : ids.filter((id) => !hidden.includes(id));
}
