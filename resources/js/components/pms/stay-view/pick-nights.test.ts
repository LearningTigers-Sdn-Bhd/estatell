import { expect, test } from 'vite-plus/test';
import {
    pickActions,
    pickLabel,
    pickLimit,
    pickNights,
    rowIndexAt,
} from './pick-nights';

type Room = App.Data.StayView.RoomRowData;

const dates = [
    '2026-10-13',
    '2026-10-14',
    '2026-10-15',
    '2026-10-16',
    '2026-10-17',
    '2026-10-18',
];
const base = {
    rowKeys: ['room-1'],
    dates,
    taken: new Set<string>(),
    limit: '2026-10-14',
};
const room = (over: Partial<Room>): Room =>
    ({ roomNumber: '202', bedId: null, ...over }) as Room;

test('a user who can book picks from the business date, else from today', () => {
    const window = { businessDate: '2026-10-13', today: '2026-10-14' };

    expect(pickLimit({ ...window, canManageReservations: true })).toBe(
        '2026-10-13',
    );
    expect(pickLimit({ ...window, canManageReservations: false })).toBe(
        '2026-10-14',
    );
});

test('the row under the pointer follows the row heights', () => {
    const heights = [56, 48, 48, 56, 48];

    expect(rowIndexAt(heights, 1, 10)).toBe(1);
    expect(rowIndexAt(heights, 1, 50)).toBe(2);
    expect(rowIndexAt(heights, 1, 100)).toBe(3);
    expect(rowIndexAt(heights, 1, 1000)).toBe(4);
    expect(rowIndexAt(heights, 2, -1)).toBe(1);
    expect(rowIndexAt(heights, 2, -50)).toBe(0);
    expect(rowIndexAt(heights, 2, -1000)).toBe(0);
});

test('a drag picks the nights from the pressed night to the pointer', () => {
    expect(
        pickNights({ ...base, from: '2026-10-15', to: '2026-10-17' }),
    ).toEqual({
        rowKeys: ['room-1'],
        firstNight: '2026-10-15',
        lastNight: '2026-10-17',
    });
});

test('a click picks one night and a drag to the left picks backwards', () => {
    expect(
        pickNights({ ...base, from: '2026-10-15', to: '2026-10-15' }),
    ).toMatchObject({ firstNight: '2026-10-15', lastNight: '2026-10-15' });
    expect(
        pickNights({ ...base, from: '2026-10-17', to: '2026-10-15' }),
    ).toMatchObject({ firstNight: '2026-10-15', lastNight: '2026-10-17' });
});

test('the pick stops before a taken night', () => {
    const taken = new Set(['room-1|2026-10-17', 'room-2|2026-10-16']);

    expect(
        pickNights({ ...base, taken, from: '2026-10-15', to: '2026-10-18' }),
    ).toMatchObject({ firstNight: '2026-10-15', lastNight: '2026-10-16' });
});

test('a box stops at the first night taken in any of its rows', () => {
    const taken = new Set(['room-2|2026-10-17']);

    expect(
        pickNights({
            ...base,
            rowKeys: ['room-1', 'room-2'],
            taken,
            from: '2026-10-15',
            to: '2026-10-18',
        }),
    ).toEqual({
        rowKeys: ['room-1', 'room-2'],
        firstNight: '2026-10-15',
        lastNight: '2026-10-16',
    });
});

test('a box stops at the first row where the pressed night is taken', () => {
    const taken = new Set(['room-3|2026-10-15']);

    expect(
        pickNights({
            ...base,
            rowKeys: ['room-1', 'room-2', 'room-3', 'room-4'],
            taken,
            from: '2026-10-15',
            to: '2026-10-16',
        })?.rowKeys,
    ).toEqual(['room-1', 'room-2']);
});

test('the pick stops at the date limit and at the loaded dates', () => {
    expect(
        pickNights({ ...base, from: '2026-10-16', to: '2026-10-01' }),
    ).toMatchObject({ firstNight: '2026-10-14', lastNight: '2026-10-16' });
    expect(
        pickNights({ ...base, from: '2026-10-16', to: '2026-11-30' }),
    ).toMatchObject({ firstNight: '2026-10-16', lastNight: '2026-10-18' });
});

test('a pressed night that is taken or too early gives no pick', () => {
    expect(
        pickNights({
            ...base,
            taken: new Set(['room-1|2026-10-15']),
            from: '2026-10-15',
            to: '2026-10-16',
        }),
    ).toBeNull();
    expect(
        pickNights({ ...base, from: '2026-10-13', to: '2026-10-15' }),
    ).toBeNull();
});

test('Block room needs one row or whole rooms, and a night from today', () => {
    const pick = {
        rowKeys: ['a', 'b'],
        firstNight: '2026-10-15',
        lastNight: '2026-10-15',
    };
    const can = {
        canManageReservations: true,
        canBlockRooms: true,
        today: '2026-10-15',
    };
    const bed = room({ bedId: 7 });

    expect(pickActions({ ...can, pick, rooms: [room({}), room({})] })).toEqual([
        'booking',
        'block',
    ]);
    expect(pickActions({ ...can, pick, rooms: [bed] })).toEqual([
        'booking',
        'block',
    ]);
    expect(pickActions({ ...can, pick, rooms: [bed, bed] })).toEqual([
        'booking',
    ]);
    expect(pickActions({ ...can, pick, rooms: [room({}), bed] })).toEqual([
        'booking',
    ]);
    expect(
        pickActions({
            ...can,
            today: '2026-10-16',
            pick,
            rooms: [room({})],
        }),
    ).toEqual(['booking']);
    expect(
        pickActions({
            ...can,
            canManageReservations: false,
            pick,
            rooms: [room({})],
        }),
    ).toEqual(['block']);
});

test('the label names the place, the dates and the nights', () => {
    const pick = {
        rowKeys: ['room-1'],
        firstNight: '2026-10-27',
        lastNight: '2026-10-29',
    };

    expect(pickLabel([room({})], pick)).toMatch(
        /^202 · \S+ – \S+ \S+ · 3 nights$/,
    );
    expect(
        pickLabel([room({})], {
            ...pick,
            firstNight: '2026-10-31',
            lastNight: '2026-10-31',
        }),
    ).toMatch(/^202 · \S+ \S+ – \S+ \S+ · 1 night$/);
});

test('the label counts the rooms and beds of a box', () => {
    const pick = {
        rowKeys: ['a', 'b', 'c'],
        firstNight: '2026-10-27',
        lastNight: '2026-10-27',
    };
    const bed = room({ bedId: 7 });

    expect(pickLabel([room({}), room({}), room({})], pick)).toMatch(
        /^3 rooms · /,
    );
    expect(pickLabel([bed, bed], pick)).toMatch(/^2 beds · /);
    expect(pickLabel([room({}), bed, bed], pick)).toMatch(/^1 room, 2 beds · /);
});
