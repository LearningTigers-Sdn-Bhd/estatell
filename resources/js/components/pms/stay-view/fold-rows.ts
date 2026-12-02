import { facilityUnitKey, unitKeyOf } from './cell-values';
import type { FacilityGroupRow, FacilityRow } from './facility-rows';
import type { TimelineRow } from './group-rows';

/** What the label of a foldable row shows: its chevron, name, (n) and type. */
export type RowFold = {
    /** The key in the counts, and the key to pass to `toggleFold`. */
    unitKey: string;
    title: string;
    detail: string;
    /** Rooms, beds or How many: the (n) after the title. */
    capacity: number;
    open: boolean;
};

/** A folded room, dorm or facility: one row with its count each night. */
export type CountRow = {
    key: string;
    kind: 'row';
    room: null;
    lane?: undefined;
    facility?: undefined;
    tally: RowFold;
    fold?: undefined;
    bedOnly?: undefined;
    sameUnitBelow?: undefined;
};

/**
 * A room, bed or facility row with what its label needs when it can fold. `fold` is on the open row that carries the
 * chevron: a room, a facility, or the first bed of a dorm. `bedOnly` is on the other beds of an open dorm, which show
 * only their bed name. `sameUnitBelow` draws a dashed line to the next bed of the same dorm.
 */
type Foldable<Row> = Row & {
    fold?: RowFold;
    bedOnly?: boolean;
    sameUnitBelow?: boolean;
};

export type GridRow =
    | Foldable<TimelineRow>
    | FacilityGroupRow
    | Foldable<FacilityRow>
    | CountRow;

/**
 * Which headings and rows are folded. `all` is the last Collapse all or Expand all, and `flipped` lists the keys
 * opened or folded one by one since. With no `all`, headings start open, and rows start folded while Cell value
 * shows numbers. Saved in the browser with the other Timeline settings.
 */
export type Folds = { all: 'open' | 'folded' | null; flipped: string[] };

export const NO_FOLDS: Folds = { all: null, flipped: [] };

export function isOpen(
    folds: Folds,
    key: string,
    openByDefault: boolean,
): boolean {
    const base = folds.all === null ? openByDefault : folds.all === 'open';

    return folds.flipped.includes(key) ? !base : base;
}

export function toggleFold(folds: Folds, key: string): Folds {
    return {
        ...folds,
        flipped: folds.flipped.includes(key)
            ? folds.flipped.filter((flipped) => flipped !== key)
            : [...folds.flipped, key],
    };
}

/** The headings to fold, from the rows built with none folded. Headings start open. */
export function foldedHeadings(
    rows: GridRow[],
    folds: Folds,
): ReadonlySet<string> {
    return new Set(
        rows.flatMap((row) =>
            row.kind === 'group' && !isOpen(folds, row.groupKey, true)
                ? [row.groupKey]
                : [],
        ),
    );
}

/**
 * Folds rooms, dorms and facilities. A folded one is a single count row. An open one keeps its own rows, and its first
 * row carries the chevron, so the bars show on the same line. While Cell value shows numbers every room, dorm and
 * facility can fold, folded by default. With Bars only a dorm can fold, open by default. Unassigned lanes and headings
 * are kept as they are. See docs/18-front-desk/03-stay-view.md#collapsible-rows.
 */
export function foldRows(
    rows: GridRow[],
    { numbers, folds }: { numbers: boolean; folds: Folds },
): GridRow[] {
    const bedsByDorm = new Map<string, number>();

    for (const row of rows) {
        if (row.kind === 'row' && row.room && row.room.bedId !== null) {
            const key = unitKeyOf(row.room);

            bedsByDorm.set(key, (bedsByDorm.get(key) ?? 0) + 1);
        }
    }

    const dormOf = (row: GridRow | undefined): string | null =>
        row?.kind === 'row' && row.room && row.room.bedId !== null
            ? unitKeyOf(row.room)
            : null;
    const result: GridRow[] = [];
    let dorm = null as { key: string; open: boolean } | null;

    rows.forEach((row, index) => {
        const unitKey = dormOf(row);

        if (unitKey === null) {
            dorm = null;
        }

        if (row.kind === 'group' || 'tally' in row || row.room === null) {
            if (row.kind === 'row' && row.facility && numbers) {
                const fold: RowFold = {
                    unitKey: facilityUnitKey(row.facility.id),
                    title: row.facility.name,
                    detail:
                        row.facility.kind === 'activity'
                            ? 'Activity'
                            : 'Facility',
                    capacity: row.facility.capacity,
                    open: false,
                };

                fold.open = isOpen(folds, fold.unitKey, false);
                result.push(fold.open ? { ...row, fold } : countRow(fold));

                return;
            }

            result.push(row);

            return;
        }

        if (unitKey === null) {
            if (!numbers) {
                result.push(row);

                return;
            }

            const fold: RowFold = {
                unitKey: row.room.key,
                title: row.room.label,
                detail: row.room.roomTypeName,
                capacity: 1,
                open: isOpen(folds, row.room.key, false),
            };

            result.push(fold.open ? { ...row, fold } : countRow(fold));

            return;
        }

        const first = dorm?.key !== unitKey;

        if (first) {
            dorm = { key: unitKey, open: isOpen(folds, unitKey, !numbers) };
        }

        const fold: RowFold = {
            unitKey,
            title: row.room.roomNumber,
            detail: row.room.roomTypeName,
            capacity: bedsByDorm.get(unitKey) ?? 0,
            open: dorm?.open ?? false,
        };

        if (!fold.open) {
            if (first) {
                result.push(countRow(fold));
            }

            return;
        }

        result.push({
            ...row,
            ...(first ? { fold } : { bedOnly: true }),
            sameUnitBelow: dormOf(rows[index + 1]) === unitKey,
        });
    });

    return result;
}

function countRow(fold: RowFold): CountRow {
    return {
        key: `count-${fold.unitKey}`,
        kind: 'row',
        room: null,
        tally: fold,
    };
}
