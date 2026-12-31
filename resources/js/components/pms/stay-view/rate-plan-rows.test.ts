import { expect, test } from 'vite-plus/test';
import type { GridRow } from './fold-rows';
import { ratePlanRows, withRatePlanRows } from './rate-plan-rows';

const rate = (roomTypeId: number, ratePlanId: number) => ({
    roomTypeId,
    roomTypeName: `Type ${roomTypeId}`,
    ratePlanId,
    ratePlanName: `Plan ${ratePlanId}`,
    pricingBasis: 'per_room' as const,
    derived: ratePlanId === 12,
    followsId: null,
    followsName: null,
    derivation: null,
    derivationValue: null,
    days: [],
});

const rates = [rate(1, 10), rate(1, 11), rate(1, 12), rate(2, 10)];

const heading = (roomTypeId: number, collapsed = false): GridRow => ({
    key: `group-type-${roomTypeId}`,
    kind: 'group',
    groupKey: `type-${roomTypeId}`,
    title: `Type ${roomTypeId}`,
    roomTypeId,
    count: 1,
    collapsed,
});

const room = (key: string) =>
    ({ key, kind: 'row', room: { key } }) as unknown as GridRow;

test('lists the picked plans that sell the room type, in the picked order', () => {
    expect(ratePlanRows(rates, 1, [11, 10]).map((row) => row.key)).toEqual([
        'rate-1-11',
        'rate-1-10',
    ]);
    expect(ratePlanRows(rates, 2, [11, 10]).map((row) => row.key)).toEqual([
        'rate-2-10',
    ]);
    expect(ratePlanRows(rates, 1, [12])[0].ratePlan.derived).toBe(true);
});

test('adds the plan rows under each open room type heading', () => {
    const rows = withRatePlanRows(
        [heading(1), room('101'), heading(2), room('201')],
        rates,
        [10, 11],
    );

    expect(rows.map((row) => row.key)).toEqual([
        'group-type-1',
        'rate-1-10',
        'rate-1-11',
        '101',
        'group-type-2',
        'rate-2-10',
        '201',
    ]);
});

test('adds nothing for one plan, a folded heading or a heading of no room type', () => {
    const rows = [heading(1), room('101')];

    expect(withRatePlanRows(rows, rates, [10])).toBe(rows);
    expect(
        withRatePlanRows([heading(1, true)], rates, [10, 11]).map(
            (row) => row.key,
        ),
    ).toEqual(['group-type-1']);
    expect(
        withRatePlanRows(
            [{ ...heading(1), roomTypeId: null } as GridRow],
            rates,
            [10, 11],
        ).map((row) => row.key),
    ).toEqual(['group-type-1']);
});
