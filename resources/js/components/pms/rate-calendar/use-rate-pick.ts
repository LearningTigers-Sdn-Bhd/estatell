import { useEffect, useRef, useState } from 'react';
import type { MouseEvent, PointerEvent } from 'react';
import {
    inSpan,
    ratePickPlans,
    ratePickSpan,
} from '@/components/pms/grid/rate-pick';
import type { RatePickSpan } from '@/components/pms/grid/rate-pick';
import type { CalendarRow } from './calendar-model';

/** The nights and plans of one room type that a drag picked. */
export type PickedRates = {
    roomTypeId: number;
    ratePlanId: number;
    ratePlanIds: number[];
    from: string;
    to: string;
};

type Pick = {
    row: number;
    column: number;
    /** Where the pressed cell starts on the screen. */
    left: number;
    top: number;
    /** The pointer has reached another cell. Until then it is a click on one night. */
    moved: boolean;
    span: RatePickSpan | null;
    planIds: number[];
};

/**
 * A mouse drag over the prices of one room type, as on the Timeline: along a row it picks nights, down or up it picks
 * more plans. The release opens them together. A click, Enter and a touch tap still open one night.
 *
 * Day use plans are priced by the hour and saved on their own, so a drag cannot start on one and passes over them.
 */
export function useRatePick({
    rows,
    dates,
    today,
    rowHeight,
    columnWidth,
    onPick,
}: {
    rows: CalendarRow[];
    dates: string[];
    today: string;
    rowHeight: number;
    columnWidth: number;
    onPick: (picked: PickedRates) => void;
}) {
    const [pick, setPick] = useState<Pick | null>(null);
    // The browser sends a click after the release of a drag. That one must not open the pressed night.
    const dragged = useRef(false);

    // Esc drops a pick in progress.
    useEffect(() => {
        if (pick === null) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                dragged.current = true;
                setPick(null);
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [pick]);

    /** The pick with the nights and plans up to the cell under the pointer. */
    const pickAt = (
        current: Pick,
        event: PointerEvent<HTMLButtonElement>,
    ): Pick => {
        const row =
            current.row + Math.floor((event.clientY - current.top) / rowHeight);
        const column =
            current.column +
            Math.floor((event.clientX - current.left) / columnWidth);

        return {
            ...current,
            moved:
                current.moved ||
                row !== current.row ||
                column !== current.column,
            span: ratePickSpan(dates, current.column, column, today),
            planIds: pickedPlans(rows, current.row, row),
        };
    };

    return {
        /** The pointer handlers of a price button. */
        handlers: (row: CalendarRow, date: string) => ({
            onPointerDown: (event: PointerEvent<HTMLButtonElement>) => {
                dragged.current = false;

                if (
                    event.pointerType !== 'mouse' ||
                    event.button !== 0 ||
                    row.kind !== 'row' ||
                    row.plan.pricingBasis === 'day_use'
                ) {
                    return;
                }

                const box = event.currentTarget.getBoundingClientRect();

                event.currentTarget.setPointerCapture(event.pointerId);
                setPick({
                    row: rows.indexOf(row),
                    column: dates.indexOf(date),
                    left: box.left,
                    top: box.top,
                    moved: false,
                    span: null,
                    planIds: [],
                });
            },
            onPointerMove: (event: PointerEvent<HTMLButtonElement>) => {
                if (pick === null) {
                    return;
                }

                const next = pickAt(pick, event);

                if (
                    next.moved !== pick.moved ||
                    next.span?.from !== pick.span?.from ||
                    next.span?.to !== pick.span?.to ||
                    next.planIds.join() !== pick.planIds.join()
                ) {
                    setPick(next);
                }
            },
            // Read from the release itself: the last move may not have rendered yet.
            onPointerUp: (event: PointerEvent<HTMLButtonElement>) => {
                if (pick === null) {
                    return;
                }

                const { moved, span, planIds } = pickAt(pick, event);

                dragged.current = moved;
                setPick(null);

                if (moved && span && row.kind === 'row') {
                    onPick({
                        roomTypeId: row.roomType.id,
                        ratePlanId: planIds[0],
                        ratePlanIds: planIds,
                        ...span,
                    });
                }
            },
            onPointerCancel: () => setPick(null),
        }),
        /** Whether this click only ends a drag. A keyboard click has no detail and always counts. */
        endsDrag: (event: MouseEvent) => event.detail !== 0 && dragged.current,
        /** The sides of the box a picked price is on, or null when it is not picked. */
        edgesOf: (row: CalendarRow, date: string) => {
            if (
                !pick?.moved ||
                row.kind !== 'row' ||
                rows[pick.row]?.roomType.id !== row.roomType.id ||
                !pick.planIds.includes(row.plan.id) ||
                !inSpan(pick.span, date)
            ) {
                return null;
            }

            return {
                top: pick.planIds[0] === row.plan.id,
                bottom: pick.planIds.at(-1) === row.plan.id,
                left: pick.span?.from === date,
                right: pick.span?.to === date,
            };
        },
    };
}

/** The plans from the pressed row to the row under the pointer, without the Day use plans between them. */
export function pickedPlans(
    rows: CalendarRow[],
    start: number,
    target: number,
): number[] {
    const dayUse = new Set(
        rows.flatMap((row) =>
            row.kind === 'row' && row.plan.pricingBasis === 'day_use'
                ? [row.plan.id]
                : [],
        ),
    );

    return ratePickPlans(
        rows.map((row) =>
            row.kind === 'row'
                ? {
                      ratePlan: {
                          roomTypeId: row.roomType.id,
                          ratePlanId: row.plan.id,
                      },
                  }
                : row,
        ),
        start,
        target,
    ).filter((id) => !dayUse.has(id));
}
