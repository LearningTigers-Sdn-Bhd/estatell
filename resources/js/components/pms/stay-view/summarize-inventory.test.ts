import { expect, test } from 'vite-plus/test';
import {
    inventoryByKind,
    orderForPosition,
    summarizeInventory,
} from './summarize-inventory';

const rooms = ['room-1', 'room-2', 'bed-3', 'bed-4'].map((key, index) => ({
    key,
    roomId: key.startsWith('bed') ? 9 : index + 1,
    bedId: key.startsWith('bed') ? index + 1 : null,
})) as App.Data.StayView.RoomRowData[];

const dates = ['2026-10-14', '2026-10-15'];

const stay = (rowKey: string, firstNight: string, lastNight: string) =>
    ({
        segments: [{ rowKey, firstNight, lastNight }],
    }) as App.Data.StayView.StayData;

test('counts occupied, blocked and available rows for each date', () => {
    const days = summarizeInventory(
        rooms,
        [
            stay('room-1', '2026-10-14', '2026-10-15'),
            stay('bed-3', '2026-10-15', '2026-10-15'),
        ],
        [
            {
                id: 1,
                roomId: 2,
                bedId: null,
                firstNight: '2026-10-14',
                lastNight: '2026-10-14',
            } as App.Data.StayView.BlockData,
        ],
        dates,
    );

    expect(days[0]).toEqual({
        date: '2026-10-14',
        total: 4,
        occupied: 1,
        blocked: 1,
        available: 2,
        occupancy: 33,
    });
    expect(days[1]).toMatchObject({
        occupied: 2,
        blocked: 0,
        available: 2,
        occupancy: 50,
    });
});

test('a block on a bed room takes every bed of it', () => {
    const [day] = summarizeInventory(
        rooms,
        [],
        [
            {
                id: 1,
                roomId: 9,
                bedId: null,
                firstNight: '2026-10-14',
                lastNight: '2026-10-14',
            } as App.Data.StayView.BlockData,
        ],
        dates,
    );

    expect(day).toMatchObject({ blocked: 2, available: 2, occupancy: 0 });
});

test('a stay in a hidden row is not counted and an empty grid has no occupancy', () => {
    const [day] = summarizeInventory(
        [rooms[0]],
        [stay('room-2', '2026-10-14', '2026-10-14')],
        [],
        dates,
    );

    expect(day).toMatchObject({ occupied: 0, available: 1 });
    expect(summarizeInventory([], [], [], dates)[0]).toMatchObject({
        total: 0,
        available: 0,
        occupancy: 0,
    });
});

test('a night with no room counts as sold for its room type', () => {
    const typed = [
        { key: 'room-1', roomTypeId: 7 },
        { key: 'room-2', roomTypeId: 7 },
        { key: 'room-3', roomTypeId: 8 },
    ] as App.Data.StayView.RoomRowData[];
    const days = summarizeInventory(
        typed,
        [
            stay('room-1', '2026-10-14', '2026-10-14'),
            stay('unassigned-7', '2026-10-14', '2026-10-15'),
            stay('unassigned-7', '2026-10-15', '2026-10-15'),
            stay('unassigned-99', '2026-10-14', '2026-10-14'),
        ],
        [],
        dates,
    );

    expect(days[0]).toMatchObject({ occupied: 2, available: 1 });
    expect(days[1]).toMatchObject({ occupied: 2, available: 1 });
});

test('rooms and beds are counted apart, with each unassigned night in its own kind', () => {
    const mixed = [
        { key: 'room-1', roomTypeId: 7, sellUnit: 'room' },
        { key: 'room-2', roomTypeId: 7, sellUnit: 'room' },
        { key: 'bed-1', roomTypeId: 8, sellUnit: 'bed' },
        { key: 'bed-2', roomTypeId: 8, sellUnit: 'bed' },
        { key: 'bed-3', roomTypeId: 8, sellUnit: 'bed' },
        { key: 'bed-4', roomTypeId: 8, sellUnit: 'bed' },
    ] as App.Data.StayView.RoomRowData[];
    const stays = [
        stay('room-1', '2026-10-14', '2026-10-14'),
        stay('unassigned-8', '2026-10-14', '2026-10-14'),
    ];
    const input = {
        rooms: mixed,
        stays,
        blocks: [],
        dates,
        mode: 'split' as const,
    };
    const [rooms, beds] = inventoryByKind({ ...input, visibleRooms: mixed });

    expect(rooms).toMatchObject({ kind: 'room', count: 2 });
    expect(rooms.byDate.get('2026-10-14')).toMatchObject({
        available: 1,
        occupancy: 50,
    });
    expect(beds).toMatchObject({ kind: 'bed', count: 4 });
    expect(beds.byDate.get('2026-10-14')).toMatchObject({
        available: 3,
        occupancy: 25,
    });

    // A filter that hides every dorm keeps the Shared row, with nothing in it.
    const filtered = inventoryByKind({
        ...input,
        visibleRooms: mixed.slice(0, 2),
    });

    expect(filtered.map(({ kind, count }) => [kind, count])).toEqual([
        ['room', 2],
        ['bed', 0],
    ]);
});

test('a property that sells one kind keeps one row', () => {
    const only = [
        { key: 'bed-1', roomTypeId: 8, sellUnit: 'bed' },
    ] as App.Data.StayView.RoomRowData[];
    const kinds = inventoryByKind({
        rooms: only,
        visibleRooms: only,
        stays: [],
        blocks: [],
        dates,
        mode: 'both',
    });

    expect(kinds.map(({ kind }) => kind)).toEqual(['all']);
});

const mixedRooms = [
    { key: 'room-1', roomTypeId: 7, sellUnit: 'room' },
    { key: 'bed-1', roomTypeId: 8, sellUnit: 'bed' },
    { key: 'bed-2', roomTypeId: 8, sellUnit: 'bed' },
] as App.Data.StayView.RoomRowData[];

const kindsFor = (mode: App.Enums.TimelineOccupancyRows) =>
    inventoryByKind({
        rooms: mixedRooms,
        visibleRooms: mixedRooms,
        stays: [stay('room-1', '2026-10-14', '2026-10-14')],
        blocks: [],
        dates,
        mode,
    });

test('Total, Split and Both choose the rows of a property that sells rooms and beds', () => {
    expect(kindsFor('total').map(({ kind }) => kind)).toEqual(['all']);
    expect(kindsFor('split').map(({ kind }) => kind)).toEqual(['room', 'bed']);
    expect(kindsFor('both').map(({ kind }) => kind)).toEqual([
        'all',
        'room',
        'bed',
    ]);

    // Total counts every room and bed as one unit.
    const [total] = kindsFor('total');

    expect(total.count).toBe(3);
    expect(total.byDate.get('2026-10-14')).toMatchObject({
        occupied: 1,
        available: 2,
        occupancy: 33,
    });
});

test('the Total row sits first at the top and last at the bottom', () => {
    const order = (position: App.Enums.OccupancyPosition) =>
        orderForPosition(kindsFor('both'), position).map(({ kind }) => kind);

    expect(order('top')).toEqual(['all', 'room', 'bed']);
    expect(order('bottom')).toEqual(['room', 'bed', 'all']);
    expect(
        orderForPosition(kindsFor('split'), 'bottom').map(({ kind }) => kind),
    ).toEqual(['room', 'bed']);
});
