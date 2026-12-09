import { expect, test } from 'vite-plus/test';
import { inSpan, ratePickPlans, ratePickSpan } from './rate-pick';

const dates = [
    '2026-12-03',
    '2026-12-04',
    '2026-12-05',
    '2026-12-06',
    '2026-12-07',
];

test('a click picks the pressed night', () => {
    expect(ratePickSpan(dates, 2, 2, '2026-12-03')).toEqual({
        from: '2026-12-05',
        to: '2026-12-05',
    });
});

test('a drag picks to the right and to the left', () => {
    expect(ratePickSpan(dates, 1, 3, '2026-12-03')).toEqual({
        from: '2026-12-04',
        to: '2026-12-06',
    });
    expect(ratePickSpan(dates, 3, 1, '2026-12-03')).toEqual({
        from: '2026-12-04',
        to: '2026-12-06',
    });
});

test('a drag past the loaded dates stops at their edge', () => {
    expect(ratePickSpan(dates, 2, 40, '2026-12-03')).toEqual({
        from: '2026-12-05',
        to: '2026-12-07',
    });
    expect(ratePickSpan(dates, 2, -5, '2026-12-03')).toEqual({
        from: '2026-12-03',
        to: '2026-12-05',
    });
});

test('nights before today are left out', () => {
    expect(ratePickSpan(dates, 3, 0, '2026-12-05')).toEqual({
        from: '2026-12-05',
        to: '2026-12-06',
    });
    expect(ratePickSpan(dates, 1, 0, '2026-12-05')).toBeNull();
});

test('a span holds its first and last night', () => {
    const span = { from: '2026-12-04', to: '2026-12-06' };

    expect(inSpan(span, '2026-12-04')).toBe(true);
    expect(inSpan(span, '2026-12-06')).toBe(true);
    expect(inSpan(span, '2026-12-07')).toBe(false);
    expect(inSpan(null, '2026-12-04')).toBe(false);
});

const planRows = [
    {},
    { ratePlan: { roomTypeId: 1, ratePlanId: 10 } },
    { ratePlan: { roomTypeId: 1, ratePlanId: 11 } },
    { ratePlan: { roomTypeId: 1, ratePlanId: 12 } },
    {},
    { ratePlan: { roomTypeId: 2, ratePlanId: 10 } },
];

test('a drag down or up picks the plan rows between, top first', () => {
    expect(ratePickPlans(planRows, 1, 1)).toEqual([10]);
    expect(ratePickPlans(planRows, 1, 3)).toEqual([10, 11, 12]);
    expect(ratePickPlans(planRows, 3, 2)).toEqual([11, 12]);
});

test('the plans stop at the room type, its heading and its rooms', () => {
    expect(ratePickPlans(planRows, 2, 5)).toEqual([11, 12]);
    expect(ratePickPlans(planRows, 1, 0)).toEqual([10]);
    expect(ratePickPlans(planRows, 0, 3)).toEqual([]);
});
