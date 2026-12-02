import { useEffect, useState } from 'react';
import type { PointerEvent } from 'react';
import { toast } from '@/components/ui/toast';
import type { GridRow } from './fold-rows';
import { rowIndexAt } from './pick-nights';
import type { Bar } from './project-bars';
import { blockRowKeys } from './project-bars';
import type { UnblockRequest } from './unblock-dialog';
import {
    blocksInBox,
    unblockNights,
    unblockPlan,
    unblockSpan,
} from './unblock-plan';
import type { NightSpan } from './unblock-plan';

type Block = App.Data.StayView.BlockData;
type Room = App.Data.StayView.RoomRowData;

/** A dashed outline of nights to unblock in one row. */
export type UnblockOutline = { rowKey: string } & NightSpan;

/**
 * An Unblock drag in progress. The pressed block, row and night, the screen x of the first night's column and the
 * pressed row's top, whether the pointer has left the pressed cell, and what the box takes so far: some nights of the
 * pressed block, or several whole blocks.
 */
type UnblockDrag = {
    block: Block;
    startRow: number;
    pressedNight: string;
    origin: number;
    top: number;
    moved: boolean;
    request: UnblockRequest;
    outlines: UnblockOutline[];
};

const MIDDLE = 'Unblock the start or the end of a block, not the middle.';

/**
 * Unblock on the Timeline: a click on a block bar picks the whole block from today, and a drag along it picks some of
 * its nights. A drag down or up over other block bars picks those blocks whole. On release the confirm Dialog opens
 * with the pick, or a toast says why it cannot, for nights in the middle of a block. Mouse only for the drag; a touch
 * tap is a click. Display only; the room block routes keep their own checks.
 */
export function useUnblockPick({
    enabled,
    rows,
    rowHeights,
    rowIndexOf,
    dates,
    blocks,
    rooms,
    today,
    columnWidth,
}: {
    enabled: boolean;
    rows: GridRow[];
    rowHeights: number[];
    rowIndexOf: ReadonlyMap<string, number>;
    dates: string[];
    blocks: Block[];
    rooms: Room[];
    today: string;
    columnWidth: number;
}) {
    const [drag, setDrag] = useState<UnblockDrag | null>(null);
    const [request, setRequest] = useState<UnblockRequest | null>(null);

    // Esc drops a drag in progress.
    useEffect(() => {
        if (drag === null) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setDrag(null);
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [drag]);

    const rowKeysOf = (block: Block) => blockRowKeys(block, rooms);
    const wholeOutlines = (picked: Block[]): UnblockOutline[] =>
        picked.flatMap((block) => {
            const span = unblockSpan(block, today);

            return span
                ? rowKeysOf(block).map((rowKey) => ({ rowKey, ...span }))
                : [];
        });
    const dateAt = (column: number) =>
        dates[Math.min(Math.max(column, 0), dates.length - 1)];

    /** What the box from the pressed cell to this row and column takes. */
    const pickTo = (
        current: Pick<
            UnblockDrag,
            'block' | 'startRow' | 'pressedNight' | 'origin' | 'top'
        >,
        targetRow: number,
        targetColumn: number,
    ): Pick<UnblockDrag, 'request' | 'outlines'> | null => {
        const to = dateAt(targetColumn);
        const step = targetRow < current.startRow ? -1 : 1;
        const rowKeys: string[] = [];

        for (
            let index = current.startRow;
            index !== targetRow + step;
            index += step
        ) {
            const row = rows[index];

            if (row?.kind === 'row' && row.room !== null && !row.facility) {
                rowKeys.push(row.key);
            }
        }

        const span =
            current.pressedNight <= to
                ? { firstNight: current.pressedNight, lastNight: to }
                : { firstNight: to, lastNight: current.pressedNight };
        const boxed = blocksInBox({ blocks, rooms, rowKeys, span, today });

        // One row keeps to the pressed block; a box over several rows with more than one block takes them whole.
        if (rowKeys.length > 1 && boxed.length > 1) {
            return {
                request: { kind: 'many', blocks: boxed },
                outlines: wholeOutlines(boxed),
            };
        }

        const nights = unblockNights({
            block: current.block,
            today,
            from: current.pressedNight,
            to,
            dates,
        });

        return nights
            ? {
                  request: { kind: 'one', block: current.block, nights },
                  outlines: rowKeysOf(current.block).map((rowKey) => ({
                      rowKey,
                      ...nights,
                  })),
              }
            : null;
    };

    /** A click or tap: the whole block from today. */
    const pickWhole = (block: Block) => {
        const nights = unblockSpan(block, today);

        if (nights) {
            setRequest({ kind: 'one', block, nights });
        }
    };

    const press = (
        block: Block,
        bar: Bar,
        event: PointerEvent<HTMLElement>,
    ) => {
        const box = event.currentTarget.getBoundingClientRect();
        const origin = box.left - (bar.start + bar.leftShift) * columnWidth;
        const column = Math.floor((event.clientX - origin) / columnWidth);
        const startRow = rowIndexOf.get(bar.rowKey) ?? -1;

        if (startRow < 0) {
            return;
        }

        const pressed = {
            block,
            startRow,
            pressedNight: dateAt(column),
            origin,
            top: box.top,
        };
        const picked = pickTo(pressed, startRow, column);

        setDrag(picked ? { ...pressed, ...picked, moved: false } : null);
    };

    const move = (event: PointerEvent<HTMLElement>) => {
        if (drag === null) {
            return;
        }

        const targetRow = rowIndexAt(
            rowHeights,
            drag.startRow,
            event.clientY - drag.top,
        );
        const column = Math.floor((event.clientX - drag.origin) / columnWidth);
        const moved =
            drag.moved ||
            targetRow !== drag.startRow ||
            dateAt(column) !== drag.pressedNight;

        if (!moved) {
            return;
        }

        const picked = pickTo(drag, targetRow, column);

        if (picked) {
            setDrag({ ...drag, ...picked, moved });
        }
    };

    const release = () => {
        if (drag === null) {
            return;
        }

        setDrag(null);

        if (!drag.moved) {
            pickWhole(drag.block);

            return;
        }

        if (
            drag.request.kind === 'one' &&
            unblockPlan(drag.request.block, drag.request.nights, today).kind ===
                'middle'
        ) {
            toast.add({ title: MIDDLE, type: 'error' });

            return;
        }

        setRequest(drag.request);
    };

    return {
        enabled,
        /** The outlines of the drag in progress. */
        outlines: drag?.outlines ?? [],
        /** The label on the first outline: the block's nights, or how many blocks. */
        label: drag?.request ?? null,
        dragging: drag !== null,
        press,
        move,
        release,
        cancel: () => setDrag(null),
        tap: pickWhole,
        /** What the confirm Dialog shows; null while closed. */
        request,
        close: () => setRequest(null),
    };
}
