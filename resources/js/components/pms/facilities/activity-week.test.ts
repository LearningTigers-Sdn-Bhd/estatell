import { expect, test } from 'vite-plus/test';
import {
    bookedSlots,
    sessionSummary,
    shiftDay,
    weekDays,
    weekRows,
} from './activity-week';

const slot = (
    name: string,
    date: string,
    startsAt: string,
    booked = 0,
    endsAt = `${String(Number(startsAt.slice(0, 2)) + 1).padStart(2, '0')}${startsAt.slice(2)}`,
) => ({
    name,
    date,
    startsAt,
    endsAt,
    booked,
    bookings: booked > 0 ? 1 : 0,
});

/** Each row as text: "06:00 Mon: A, B" for an hour (Monday's cell only), "gap 08:00–10:00" for a gap. */
const describe = (rows: ReturnType<typeof weekRows<ReturnType<typeof slot>>>) =>
    rows.map((row) =>
        row.kind === 'gap'
            ? `gap ${row.from}–${row.to}`
            : `${row.hour} ${(row.days['2026-11-30'] ?? []).map((one) => `${one.name} ${one.startsAt}`).join(', ')}`,
    );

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

test('rows are the hours sessions start in, and a cell sorts by start time, then server order', () => {
    const rows = weekRows([
        slot('Public onsen', '2026-11-30', '06:30', 0, '07:00'),
        slot('River Safari', '2026-11-30', '06:00', 0, '08:00'),
        slot('Public onsen', '2026-11-30', '06:00', 0, '06:30'),
        slot('Morning Hike', '2026-12-01', '07:00'),
    ]);

    expect(describe(rows)).toEqual([
        '06:00 River Safari 06:00, Public onsen 06:00, Public onsen 06:30',
        '07:00 ',
    ]);
    expect(rows[1].kind === 'hour' && rows[1].days['2026-12-01'].length).toBe(
        1,
    );
});

test('a gap of an hour or more with nothing running gets a row from the latest end to the next start', () => {
    expect(
        describe(
            weekRows([
                slot('Morning Hike', '2026-11-30', '07:00', 0, '08:00'),
                slot('Coral Diving', '2026-11-30', '10:00', 0, '11:00'),
                slot('Night Walk', '2026-11-30', '11:30', 0, '12:00'),
            ]),
        ),
    ).toEqual([
        '07:00 Morning Hike 07:00',
        'gap 08:00–10:00',
        '10:00 Coral Diving 10:00',
        '11:00 Night Walk 11:30',
    ]);
});

test('a long session still running fills the time, so it is no gap', () => {
    expect(
        describe(
            weekRows([
                slot('River Safari', '2026-11-30', '06:00', 0, '09:30'),
                slot('Coral Diving', '2026-11-30', '10:00', 0, '11:00'),
            ]),
        ),
    ).toEqual(['06:00 River Safari 06:00', '10:00 Coral Diving 10:00']);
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
    ).toBe('1 session booked, 11 people.');
    expect(
        sessionSummary([
            slot('Night Walk', '2026-11-30', '20:00', 1),
            slot('River Safari', '2026-12-01', '06:00', 4),
        ]),
    ).toBe('2 sessions booked, 5 people.');
    expect(
        sessionSummary([slot('River Safari', '2026-11-30', '16:00')]),
    ).toBeNull();
});

test('the calendar keeps only booked sessions', () => {
    expect(
        bookedSlots([
            slot('River Safari', '2026-11-30', '06:00', 11),
            slot('River Safari', '2026-11-30', '16:00'),
            slot('Night Walk', '2026-12-02', '20:00'),
        ]).map((one) => `${one.name} ${one.date} ${one.startsAt}`),
    ).toEqual(['River Safari 2026-11-30 06:00']);
});
