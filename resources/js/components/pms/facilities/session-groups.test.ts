import { expect, test } from 'vite-plus/test';
import { paxOf, placesLine, sessionGroups } from './session-groups';

type Session = App.Data.Facilities.FacilityDaySessionData;
type Row = App.Data.Facilities.ActivitySessionRowData;

const row = (id: number, adults: number, children: number): Row =>
    ({ id, adults, children }) as Row;

const session = (over: Partial<Session>): Session => ({
    startsAt: '09:00',
    endsAt: '10:00',
    booked: 0,
    capacity: 9,
    unit: 'people',
    fromRooms: 0,
    nonRoom: 0,
    rows: [],
    ...over,
});

test('each session is a group headed by its times and the Session Sheet sentence', () => {
    const [empty, booked] = sessionGroups([
        session({}),
        session({
            startsAt: '12:00',
            endsAt: '13:00',
            booked: 3,
            fromRooms: 1,
            nonRoom: 2,
            rows: [row(1, 1, 0), row(2, 1, 1)],
        }),
    ]);

    expect(empty).toMatchObject({
        time: '09:00–10:00',
        heading: 'No one booked yet. 9 places open.',
        rows: [],
    });
    expect(booked).toMatchObject({
        time: '12:00–13:00',
        heading: '3 of 9 people booked, 1 from rooms and 2 non-room.',
        adults: 2,
        children: 1,
        over: false,
    });
});

test('an overbooked session warns, and a facility day counts its bookings', () => {
    expect(
        sessionGroups([session({ booked: 10, rows: [row(1, 10, 0)] })])[0].over,
    ).toBe(true);
    expect(
        sessionGroups([
            session({
                startsAt: null,
                endsAt: null,
                booked: null,
                rows: [row(1, 2, 0)],
            }),
        ])[0].heading,
    ).toBe('1 booking, by start time.');
});

test('the pax of some rows add up for the Total', () => {
    expect(paxOf([row(1, 2, 1), row(2, 3, 0)])).toEqual({
        adults: 5,
        children: 1,
    });
    expect(placesLine({ booked: 4, capacity: 5, unit: 'items' }, null)).toBe(
        '4 of 5 items booked.',
    );
});
