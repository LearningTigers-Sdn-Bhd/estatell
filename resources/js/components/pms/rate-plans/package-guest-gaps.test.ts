import { expect, test } from 'vite-plus/test';
import { packageGuestGaps } from './package-guest-gaps';

const row = (
    min: string,
    max: string,
    from = '2027-01-01',
    to = '2027-12-31',
) => ({ arrival_from: from, arrival_to: to, min_pax: min, max_pax: max });

test.each([
    [
        'one guest only',
        [row('1', '1')],
        'Bookings for 2 or more guests have no price.',
    ],
    [
        'the TK09 sheet',
        [row('6', '8'), row('2', '2'), row('3', '5')],
        'Bookings for 1 guest, or 9 or more guests, have no price.',
    ],
    [
        'a gap in the middle',
        [row('1', '2'), row('6', '')],
        'Bookings for 3–5 guests have no price.',
    ],
    [
        'three gaps',
        [row('2', '3'), row('5', '6')],
        'Bookings for 1 guest, 4 guests, or 7 or more guests, have no price.',
    ],
    [
        'no fewest',
        [row('', '4')],
        'Bookings for 5 or more guests have no price.',
    ],
])('warns about the guests with no price: %s', (_, rows, message) => {
    expect(packageGuestGaps(rows)).toEqual([message]);
});

test.each([
    ['any number of guests', [row('', '')]],
    ['ranges that cover every guest count', [row('1', '2'), row('3', '')]],
    ['a range up to the largest allowed', [row('1', '99')]],
    ['no rows', []],
    ['a row with no dates yet', [row('1', '1', '', '')]],
    [
        'dates with no price between two seasons',
        [
            row('', '', '2027-01-01', '2027-03-31'),
            row('', '', '2027-06-01', '2027-08-31'),
        ],
    ],
])('does not warn: %s', (_, rows) => {
    expect(packageGuestGaps(rows)).toEqual([]);
});

test('names the arrival dates when only some of them have the gap', () => {
    expect(
        packageGuestGaps([
            row('', '', '2027-01-01', '2027-06-30'),
            row('2', '', '2027-07-01', '2027-08-31'),
        ]),
    ).toEqual([
        'Arrivals 01 Jul 2027 – 31 Aug 2027: bookings for 1 guest have no price.',
    ]);
});

test('says it once without dates when every season has the same gap', () => {
    expect(
        packageGuestGaps([
            row('2', '', '2027-01-01', '2027-06-30'),
            row('2', '', '2027-09-01', '2027-12-31'),
        ]),
    ).toEqual(['Bookings for 1 guest have no price.']);
});

test('checks the days of a range that covers only part of another period', () => {
    expect(
        packageGuestGaps([
            row('1', '2', '2027-01-01', '2027-12-31'),
            row('3', '', '2027-01-01', '2027-06-30'),
        ]),
    ).toEqual([
        'Arrivals 01 Jul 2027 – 31 Dec 2027: bookings for 3 or more guests have no price.',
    ]);
});
