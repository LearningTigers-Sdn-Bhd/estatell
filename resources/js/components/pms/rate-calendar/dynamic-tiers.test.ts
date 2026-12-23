import { expect, test } from 'vite-plus/test';
import {
    changedPrice,
    percentAt,
    stepPercent,
    tierRange,
    tierSteps,
    toRows,
} from './dynamic-tiers';
import type { TierRow } from './dynamic-tiers';

const row = (occupancy_from: string, percent = '10'): TierRow => ({
    occupancy_from,
    percent,
});

test('a tier covers the occupancy up to the next higher one, in any order', () => {
    const rows = [row('70'), row('0'), row('90'), row('30')];

    expect(rows.map((_, index) => tierRange(rows, index))).toEqual([
        '70% to 89%',
        '0% to 29%',
        '90% and above',
        '30% to 69%',
    ]);
});

test('a row without a clear start has no range', () => {
    const rows = [row(''), row('50'), row('50'), row('80')];

    expect(rows.map((_, index) => tierRange(rows, index))).toEqual([
        null,
        null,
        null,
        '80% and above',
    ]);
});

test('saved percents lose their trailing zeros', () => {
    expect(
        toRows([
            { occupancyFrom: 0, percent: '-10.00' },
            { occupancyFrom: 70, percent: '12.50' },
        ]),
    ).toEqual([row('0', '-10'), row('70', '12.5')]);
});

test('the buttons go to the next multiple of 5, through 0 and up to the limits', () => {
    expect(stepPercent('10', 1)).toBe('15');
    expect(stepPercent('12.5', -1)).toBe('10');
    expect(stepPercent('5', -1)).toBe('0');
    expect(stepPercent('0', -1)).toBe('-5');
    expect(stepPercent('', 1)).toBe('5');
    expect(stepPercent('-90', -1)).toBe('-90');
    expect(stepPercent('300', 1)).toBe('300');
});

test('the scale covers 0 to 100, with the saved rate below the lowest tier', () => {
    expect(tierSteps([row('70', '15'), row('30', '-5'), row('')])).toEqual([
        { from: 0, to: 30, percent: 0 },
        { from: 30, to: 70, percent: -5 },
        { from: 70, to: 100, percent: 15 },
    ]);
});

test('a night takes the highest tier it reaches', () => {
    const rows = [row('70', '15'), row('30', '-5')];

    expect([0, 29, 30, 69, 70, 100].map((at) => percentAt(rows, at))).toEqual([
        0, 0, -5, -5, 15, 15,
    ]);
});

test('a price is rounded half up, in the decimals of the currency', () => {
    expect(changedPrice('200.00', 15)).toBe('230.00');
    expect(changedPrice('99.99', -10)).toBe('89.99');
    expect(changedPrice('0.50', 1)).toBe('0.51');
    expect(changedPrice('100.10', 12.5)).toBe('112.61');
    expect(changedPrice('15000', 15)).toBe('17250');
});
