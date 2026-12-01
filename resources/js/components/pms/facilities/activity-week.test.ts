import { expect, test } from 'vite-plus/test';
import { sessionSummary, shiftDay, weekDays, weekRows } from './activity-week';

const slot = (name: string, date: string, startsAt: string, booked = 0) => ({
    name,
    date,
    startsAt,
    booked,
    bookings: booked > 0 ? 1 : 0,
});

test('the week runs seven days from its Monday, across a month end', () => {
    expect(weekDays('2026-11-30')).toEqual([
        '2026-11-30',
        '2026-12-01',
        '2026-12-02',
        '2026-12-03',
        '2026-12-04',
        '2026-12-05',
        '2026-12-06',
    ]);
    expect(shiftDay('2026-12-06', 1)).toBe('2026-12-07');
});

test('rows are the start times in use, in time order, and same-time sessions stack in server order', () => {
    const rows = weekRows([
        slot('River Safari', '2026-11-30', '06:00'),
        slot('Bilit Ox-Bow', '2026-11-30', '09:00'),
        slot('Boat Cruise', '2026-11-30', '09:00'),
        slot('Night Walk', '2026-12-01', '20:00'),
        slot('Bilit Ox-Bow', '2026-12-01', '09:00'),
    ]);

    expect(rows.map((row) => row.startsAt)).toEqual([
        '06:00',
        '09:00',
        '20:00',
    ]);
    expect(rows[1].days['2026-11-30'].map((one) => one.name)).toEqual([
        'Bilit Ox-Bow',
        'Boat Cruise',
    ]);
    expect(rows[1].days['2026-12-01'].map((one) => one.name)).toEqual([
        'Bilit Ox-Bow',
    ]);
    expect(rows[0].days['2026-12-01']).toBeUndefined();
});

test('no sessions give no rows and no summary', () => {
    expect(weekRows([])).toEqual([]);
    expect(sessionSummary([])).toBeNull();
});

test('the summary counts booked sessions and people', () => {
    expect(
        sessionSummary([
            slot('River Safari', '2026-11-30', '06:00', 11),
            slot('River Safari', '2026-11-30', '16:00'),
        ]),
    ).toBe('1 of 2 sessions booked · 11 people');
    expect(sessionSummary([slot('Night Walk', '2026-11-30', '20:00', 1)])).toBe(
        '1 of 1 session booked · 1 person',
    );
});
