import { expect, test } from 'vite-plus/test';
import { addPercents, holidayAt, toHolidayRows } from './dynamic-holidays';
import type { HolidayRow } from './dynamic-holidays';

const calendars = [
    {
        id: 1,
        name: 'Public holidays',
        dates: [
            {
                id: 10,
                name: 'Hari Raya',
                startsOn: '2027-03-10',
                endsOn: '2027-03-11',
            },
            {
                id: 11,
                name: 'Labour Day',
                startsOn: '2027-05-01',
                endsOn: '2027-05-01',
            },
        ],
    },
    {
        id: 2,
        name: 'School holidays',
        dates: [
            {
                id: 20,
                name: 'Term break',
                startsOn: '2027-03-01',
                endsOn: '2027-03-31',
            },
        ],
    },
];

const row = (
    calendar_id: string,
    percent: string,
    date_id = '',
): HolidayRow => ({ calendar_id, date_id, percent });

test('a date wins over its calendar, also when it is lower', () => {
    const rows = [row('1', '20'), row('1', '5', '10')];

    expect(holidayAt(rows, calendars, '2027-03-11')).toEqual({
        name: 'Hari Raya',
        percent: 5,
    });
    expect(holidayAt(rows, calendars, '2027-05-01')?.percent).toBe(20);
    expect(holidayAt(rows, calendars, '2027-03-12')).toBeNull();
});

test('the highest percent counts when two dates share a night', () => {
    const rows = [row('2', '10'), row('1', '40', '10')];

    expect(holidayAt(rows, calendars, '2027-03-10')?.percent).toBe(40);
    expect(holidayAt(rows, calendars, '2027-03-12')?.percent).toBe(10);
});

test('a row that is not filled in yet changes nothing', () => {
    expect(holidayAt([row('1', '')], calendars, '2027-05-01')).toBeNull();
});

test('the two changes add up, inside the limits', () => {
    expect(addPercents(15, 20)).toBe(35);
    expect(addPercents(-60, -60)).toBe(-90);
    expect(addPercents(200, 200)).toBe(300);
});

test('saved rows lose their trailing zeros', () => {
    expect(
        toHolidayRows([
            { calendarId: 1, dateId: null, percent: '20.00' },
            { calendarId: 1, dateId: 10, percent: '-12.50' },
        ]),
    ).toEqual([row('1', '20'), row('1', '-12.5', '10')]);
});
