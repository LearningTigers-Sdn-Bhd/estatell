import { expect, test } from 'vite-plus/test';
import { pickLabel, pickLimit, pickNights } from './pick-nights';

const dates = [
    '2026-10-13',
    '2026-10-14',
    '2026-10-15',
    '2026-10-16',
    '2026-10-17',
    '2026-10-18',
];
const base = {
    rowKey: 'room-1',
    dates,
    taken: new Set<string>(),
    limit: '2026-10-14',
};

test('a user who can book picks from the business date, else from today', () => {
    const window = { businessDate: '2026-10-13', today: '2026-10-14' };

    expect(pickLimit({ ...window, canManageReservations: true })).toBe(
        '2026-10-13',
    );
    expect(pickLimit({ ...window, canManageReservations: false })).toBe(
        '2026-10-14',
    );
});

test('a drag picks the nights from the pressed night to the pointer', () => {
    expect(
        pickNights({ ...base, from: '2026-10-15', to: '2026-10-17' }),
    ).toEqual({
        rowKey: 'room-1',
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

test('the label names the place, the dates and the nights', () => {
    const room = {
        roomNumber: '202',
        bedId: null,
    } as App.Data.StayView.RoomRowData;

    expect(
        pickLabel(room, {
            rowKey: 'room-1',
            firstNight: '2026-10-27',
            lastNight: '2026-10-29',
        }),
    ).toMatch(/^202 · \S+ – \S+ \S+ · 3 nights$/);
    expect(
        pickLabel(room, {
            rowKey: 'room-1',
            firstNight: '2026-10-31',
            lastNight: '2026-10-31',
        }),
    ).toMatch(/^202 · \S+ \S+ – \S+ \S+ · 1 night$/);
});
