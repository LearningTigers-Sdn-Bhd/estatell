/** The nights a drag along a rate row picks, both included. */
export type RatePickSpan = { from: string; to: string };

/**
 * The nights from the pressed column to the column under the pointer, in either direction. The pointer is kept to the
 * loaded dates, and nights before `today` are left out, because a past night sells nothing. Null when no night is left.
 */
export function ratePickSpan(
    dates: string[],
    start: number,
    target: number,
    today: string,
): RatePickSpan | null {
    if (dates.length === 0 || start < 0 || start >= dates.length) {
        return null;
    }

    const end = Math.min(Math.max(target, 0), dates.length - 1);
    const first = dates[Math.min(start, end)];
    const last = dates[Math.max(start, end)];
    const from = first < today ? today : first;

    return from > last ? null : { from, to: last };
}

/** Whether a night is inside a span. Dates are `Y-m-d`, so they compare as text. */
export function inSpan(span: RatePickSpan | null, date: string): boolean {
    return span !== null && date >= span.from && date <= span.to;
}
