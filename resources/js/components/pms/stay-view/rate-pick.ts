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

type RowPlan = { roomTypeId: number; ratePlanId: number };

/** The plan of a plan row, or undefined for any other grid row. */
function planOf(row: object | undefined): RowPlan | undefined {
    return row !== undefined && 'ratePlan' in row
        ? (row.ratePlan as RowPlan)
        : undefined;
}

/**
 * The plans a drag picks down or up across plan rows: from the pressed row towards the row under the pointer, while
 * the rows are plan rows of the pressed room type. So the box stops at the room type's heading and its rooms. In row
 * order, top first.
 */
export function ratePickPlans(
    rows: readonly object[],
    start: number,
    target: number,
): number[] {
    const roomTypeId = planOf(rows[start])?.roomTypeId;

    if (roomTypeId === undefined) {
        return [];
    }

    const step = target < start ? -1 : 1;
    const picked: { index: number; ratePlanId: number }[] = [];

    for (let index = start; index !== target + step; index += step) {
        const plan = planOf(rows[index]);

        if (!plan || plan.roomTypeId !== roomTypeId) {
            break;
        }

        picked.push({ index, ratePlanId: plan.ratePlanId });
    }

    return picked
        .sort((first, second) => first.index - second.index)
        .map((row) => row.ratePlanId);
}
