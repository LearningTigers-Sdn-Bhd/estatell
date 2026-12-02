import { blockRowKeys } from './project-bars';
import { dayAfter } from './stay-places';

type Block = App.Data.StayView.BlockData;
type Room = App.Data.StayView.RoomRowData;

/** Nights of a block, first to last, both included. */
export type NightSpan = { firstNight: string; lastNight: string };

/** What saving an Unblock of some nights of one block does. */
export type UnblockPlan =
    | { kind: 'cancel' }
    | { kind: 'end' }
    | { kind: 'end-earlier'; endsOn: string }
    | { kind: 'start-later'; startsOn: string }
    | { kind: 'middle' };

function dayBefore(date: string): string {
    const previous = new Date(`${date}T00:00:00Z`);

    previous.setUTCDate(previous.getUTCDate() - 1);

    return previous.toISOString().slice(0, 10);
}

function format(date: string, options: Intl.DateTimeFormatOptions): string {
    return new Intl.DateTimeFormat('en-GB', {
        ...options,
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));
}

/**
 * Nights as a person reads them, both ends included, in the app's `en-GB` dates: "7 – 11 Dec", "30 Nov – 2 Dec" or
 * "7 Dec". With `weekday`: "Mon 7 – Thu 10 Dec".
 */
export function nightsRange(
    { firstNight, lastNight }: NightSpan,
    weekday = false,
): string {
    const day = weekday
        ? ({ weekday: 'short', day: 'numeric' } as const)
        : ({ day: 'numeric' } as const);
    const last = format(lastNight, { ...day, month: 'short' });

    if (firstNight === lastNight) {
        return last;
    }

    const sameMonth = firstNight.slice(0, 7) === lastNight.slice(0, 7);

    return `${format(firstNight, sameMonth ? day : { ...day, month: 'short' })} – ${last}`;
}

/** How many nights a span holds, both ends included. */
export function nightsIn({ firstNight, lastNight }: NightSpan): number {
    return (
        Math.round(
            (Date.parse(`${lastNight}T00:00:00Z`) -
                Date.parse(`${firstNight}T00:00:00Z`)) /
                86_400_000,
        ) + 1
    );
}

/**
 * The nights a block keeps after an Unblock, or null when none are left (a cancel, or an end on its first night).
 */
export function nightsLeft(
    block: Block,
    plan: UnblockPlan,
    today: string,
): NightSpan | null {
    switch (plan.kind) {
        case 'end-earlier':
            return { firstNight: block.firstNight, lastNight: plan.endsOn };
        case 'start-later':
            return { firstNight: plan.startsOn, lastNight: block.lastNight };
        case 'end':
            return block.firstNight < today
                ? { firstNight: block.firstNight, lastNight: dayBefore(today) }
                : null;
        default:
            return null;
    }
}

/** Whether a block has begun: its first night is today or earlier. A begun block ends; one not begun is cancelled. */
export function hasStarted(block: Block, today: string): boolean {
    return block.firstNight <= today;
}

/**
 * The nights of a block that can be unblocked: from today, or its first night when that is later, to its last night.
 * A block whose last night is before today has none.
 */
export function unblockSpan(block: Block, today: string): NightSpan | null {
    const firstNight = block.firstNight > today ? block.firstNight : today;

    return block.lastNight < firstNight
        ? null
        : { firstNight, lastNight: block.lastNight };
}

/**
 * The nights a drag along a block bar picks, from the pressed night to the night under the pointer, kept inside the
 * block's `unblockSpan()`. A night at or past the edge of the loaded dates stands for the rest of the block that way,
 * so a block that runs on past the window can still be unblocked to its end.
 */
export function unblockNights({
    block,
    today,
    from,
    to,
    dates,
}: {
    block: Block;
    today: string;
    from: string;
    to: string;
    dates: string[];
}): NightSpan | null {
    const span = unblockSpan(block, today);

    if (span === null) {
        return null;
    }

    const reach = (date: string) =>
        date >= dates[dates.length - 1]
            ? span.lastNight
            : date <= dates[0]
              ? span.firstNight
              : date;
    const clamp = (date: string) =>
        date < span.firstNight
            ? span.firstNight
            : date > span.lastNight
              ? span.lastNight
              : date;
    const start = clamp(from);
    const end = clamp(reach(to));

    return start <= end
        ? { firstNight: start, lastNight: end }
        : { firstNight: end, lastNight: start };
}

/**
 * How to unblock the picked nights of one block (see docs/18-front-desk/07-timeline-editing.md#unblock): every night of
 * a block not begun cancels it; from today to the last night ends a begun block; a later night to the last night ends
 * it earlier; the first night to an earlier night starts a block not begun later. Anything else is the middle, which
 * would split the block.
 */
export function unblockPlan(
    block: Block,
    nights: NightSpan,
    today: string,
): UnblockPlan {
    const started = hasStarted(block, today);
    const toTheEnd = nights.lastNight === block.lastNight;

    if (toTheEnd && !started && nights.firstNight === block.firstNight) {
        return { kind: 'cancel' };
    }

    if (toTheEnd && started && nights.firstNight <= today) {
        return { kind: 'end' };
    }

    if (toTheEnd) {
        return { kind: 'end-earlier', endsOn: dayBefore(nights.firstNight) };
    }

    if (!started && nights.firstNight === block.firstNight) {
        return { kind: 'start-later', startsOn: dayAfter(nights.lastNight) };
    }

    return { kind: 'middle' };
}

/**
 * The open blocks a box over several rows takes: every block on those rows that shares a night with the box's columns
 * and still has a night to unblock, each once (a whole-room block shows on every bed row of a dorm).
 */
export function blocksInBox({
    blocks,
    rooms,
    rowKeys,
    span,
    today,
}: {
    blocks: Block[];
    rooms: Room[];
    rowKeys: string[];
    span: NightSpan;
    today: string;
}): Block[] {
    const rows = new Set(rowKeys);

    return blocks.filter(
        (block) =>
            block.firstNight <= span.lastNight &&
            block.lastNight >= span.firstNight &&
            unblockSpan(block, today) !== null &&
            blockRowKeys(block, rooms).some((rowKey) => rows.has(rowKey)),
    );
}

/** Several blocks unblock whole, from today: a begun block ends and one not begun is cancelled. */
export function bulkUnblockPlan(
    blocks: Block[],
    today: string,
): { end: Block[]; cancel: Block[] } {
    return {
        end: blocks.filter((block) => hasStarted(block, today)),
        cancel: blocks.filter((block) => !hasStarted(block, today)),
    };
}
