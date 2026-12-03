import { expect, test } from 'vite-plus/test';
import { cellText, cellValues, headingTotals } from './cell-values';
import { buildRows } from './group-rows';

type Room = App.Data.StayView.RoomRowData;
type Stay = App.Data.StayView.StayData;
type Block = App.Data.StayView.BlockData;

const room = (key: string, roomId: number, bedId: number | null = null) =>
    ({
        key,
        roomId,
        bedId,
        roomNumber: String(roomId),
        label: bedId === null ? String(roomId) : `Bed ${bedId}`,
        roomGroupId: 1,
        roomGroupName: 'Garden',
        roomTypeId: bedId === null ? 1 : 2,
        roomTypeName: bedId === null ? 'Garden Room' : 'Dorm',
    }) as Room;

const rooms = [
    room('room-1', 1),
    room('room-2', 2),
    room('bed-31', 3, 31),
    room('bed-32', 3, 32),
    room('bed-33', 3, 33),
];

const dates = ['2026-11-27', '2026-11-28'];

const stay = (rowKey: string, firstNight: string, lastNight: string) =>
    ({ segments: [{ rowKey, firstNight, lastNight }] }) as Stay;

const block = (roomId: number, bedId: number | null, night: string) =>
    ({ id: 1, roomId, bedId, firstNight: night, lastNight: night }) as Block;

const values = (stays: Stay[], blocks: Block[] = []) =>
    cellValues({
        rooms,
        stays,
        blocks,
        facilities: [],
        facilityCells: [],
        dates,
    });

test('a room counts 1 or 0 for the nights a stay holds', () => {
    const counts = values([stay('room-1', '2026-11-27', '2026-11-27')]);

    expect(counts.get('room-1')).toEqual([
        { used: 1, free: 0, blocked: false },
        { used: 0, free: 1, blocked: false },
    ]);
});

test('a dorm counts beds and leaves a blocked bed out of both numbers', () => {
    const counts = values(
        [stay('bed-31', '2026-11-27', '2026-11-28')],
        [block(3, 32, '2026-11-27')],
    );

    expect(counts.get('dorm-3')).toEqual([
        { used: 1, free: 1, blocked: false },
        { used: 1, free: 2, blocked: false },
    ]);
    expect(counts.has('bed-31')).toBe(false);
});

test('a blocked room shows a dash in both modes', () => {
    const [night] =
        values([], [block(2, null, '2026-11-27')]).get('room-2') ?? [];

    expect(cellText(night, 'occupancy')).toBe('–');
    expect(cellText(night, 'availability')).toBe('–');
});

test('Occupancy leaves 0 blank, and Availability keeps it', () => {
    const empty = { used: 0, free: 1, blocked: false };
    const full = { used: 1, free: 0, blocked: false };

    expect(cellText(empty, 'occupancy')).toBe('');
    expect(cellText(empty, 'bars')).toBe('');
    expect(cellText(full, 'occupancy')).toBe('1');
    expect(cellText(full, 'availability')).toBe('0');
});

test('units with no room are not counted', () => {
    const counts = values([stay('unassigned-1-0', '2026-11-27', '2026-11-28')]);

    expect(counts.get('room-1')?.[0].used).toBe(0);
    expect(counts.has('unassigned-1-0')).toBe(false);
});

test('a facility uses the busiest time and frees the rest of its How many', () => {
    const counts = cellValues({
        rooms: [],
        stays: [],
        blocks: [],
        facilities: [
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
        facilityCells: [
            {
                facilityId: 7,
                date: '2026-11-27',
                booked: 2,
                full: false,
                bookings: 3,
                tentative: 0,
            },
        ],
        dates,
    });

    expect(counts.get('facility-7')?.map((night) => night.used)).toEqual([
        2, 0,
    ]);
    expect(
        counts
            .get('facility-7')
            ?.map((night) => cellText(night, 'availability')),
    ).toEqual(['3', '5']);
});

test('a heading sums its rooms and dorms, and a lane heading has no total', () => {
    const counts = values(
        [stay('room-1', '2026-11-27', '2026-11-27')],
        [block(2, null, '2026-11-27')],
    );
    const rows = buildRows(rooms, 'room_type', new Set(), [
        {
            roomTypeId: 9,
            roomTypeName: 'Suite',
            units: 1,
            rowKeys: ['unassigned-9-0'],
        },
    ]);
    const totals = headingTotals(rows, counts, dates);

    expect(totals.get('type-1')).toEqual([
        { used: 1, free: 0, blocked: false },
        { used: 0, free: 2, blocked: false },
    ]);
    expect(totals.get('type-2')?.[0]).toEqual({
        used: 0,
        free: 3,
        blocked: false,
    });
    expect(totals.has('type-9')).toBe(false);
});
