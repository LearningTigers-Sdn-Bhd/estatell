import { expect, test } from 'vite-plus/test';
import { buildFacilityRows } from './facility-rows';
import {
    foldedHeadings,
    foldRows,
    isOpen,
    NO_FOLDS,
    toggleFold,
} from './fold-rows';
import type { Folds, GridRow } from './fold-rows';
import { buildRows } from './group-rows';

type Room = App.Data.StayView.RoomRowData;

const room = (key: string, roomId: number, bedId: number | null = null) =>
    ({
        key,
        roomId,
        bedId,
        roomNumber: String(roomId),
        label: bedId === null ? String(roomId) : `Bed ${bedId}`,
        roomGroupId: 1,
        roomGroupName: 'Garden',
        roomTypeId: 1,
        roomTypeName: 'Garden Room',
    }) as Room;

const rows: GridRow[] = [
    ...buildRows(
        [room('room-1', 1), room('bed-31', 3, 31), room('bed-32', 3, 32)],
        'room_group',
    ),
    ...buildFacilityRows(
        [
            {
                id: 7,
                name: 'Meeting Room',
                kind: 'facility',
                capacity: 5,
                single: false,
                unit: 'items',
                bookedBy: 'item',
            },
        ],
        new Set(),
    ),
];

const keys = (list: GridRow[]) => list.map((row) => row.key);

test('with numbers every room and dorm starts folded to its count row, and facilities never fold', () => {
    expect(keys(foldRows(rows, { numbers: true, folds: NO_FOLDS }))).toEqual([
        'group-1',
        'count-room-1',
        'count-dorm-3',
        'group-facilities',
        'facility-7',
    ]);
});

test('an open row shows its bars on the same row, and a dorm puts its first bed there', () => {
    const folds = toggleFold(toggleFold(NO_FOLDS, 'room-1'), 'dorm-3');
    const open = foldRows(rows, { numbers: true, folds });

    expect(keys(open)).toEqual([
        'group-1',
        'room-1',
        'bed-31',
        'bed-32',
        'group-facilities',
        'facility-7',
    ]);

    const [, room, firstBed, secondBed] = open;

    expect(room.kind === 'row' && room.fold).toMatchObject({
        unitKey: 'room-1',
        open: true,
    });
    expect(firstBed.kind === 'row' && firstBed.fold).toMatchObject({
        unitKey: 'dorm-3',
        title: '3',
        capacity: 2,
    });
    expect(firstBed).toMatchObject({ sameUnitBelow: true });
    expect(secondBed).toMatchObject({ bedOnly: true, sameUnitBelow: false });
});

test('with Bars only a dorm folds, open until it is folded', () => {
    expect(keys(foldRows(rows, { numbers: false, folds: NO_FOLDS }))).toEqual([
        'group-1',
        'room-1',
        'bed-31',
        'bed-32',
        'group-facilities',
        'facility-7',
    ]);

    const folded = foldRows(rows, {
        numbers: false,
        folds: toggleFold(NO_FOLDS, 'dorm-3'),
    });

    expect(keys(folded)).toEqual([
        'group-1',
        'room-1',
        'count-dorm-3',
        'group-facilities',
        'facility-7',
    ]);
});

test('Collapse all folds every heading and row, and Expand all opens them', () => {
    const collapsed: Folds = { all: 'folded', flipped: [] };

    expect([...foldedHeadings(rows, collapsed)]).toEqual([
        'group-1',
        'facilities',
    ]);
    expect(isOpen(collapsed, 'dorm-3', true)).toBe(false);

    const expanded: Folds = { all: 'open', flipped: [] };

    expect(foldedHeadings(rows, expanded).size).toBe(0);
    expect(keys(foldRows(rows, { numbers: true, folds: expanded }))).toContain(
        'facility-7',
    );
});
