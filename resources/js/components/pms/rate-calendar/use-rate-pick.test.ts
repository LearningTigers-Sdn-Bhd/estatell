import { expect, test } from 'vite-plus/test';
import type { CalendarRow } from './calendar-model';
import { rangePlansOf } from './calendar-model';
import { pickedPlans } from './use-rate-pick';

type RoomType = App.Data.Rates.RateCalendarRoomTypeData;
type Plan = App.Data.Rates.RateCalendarPlanData;

const plan = (id: number, pricingBasis: Plan['pricingBasis'] = 'per_room') =>
    ({
        id,
        name: `Plan ${id}`,
        pricingBasis,
        derived: false,
        followsName: null,
        cells: [{ date: '2026-12-24', amount: '200.00' }],
    }) as unknown as Plan;
const garden = {
    id: 1,
    plans: [plan(1), plan(2, 'package'), plan(3, 'day_use'), plan(4)],
} as unknown as RoomType;
const sea = { id: 2, plans: [plan(1)] } as unknown as RoomType;
const rows = [garden, sea].flatMap((roomType) => [
    { key: `group-${roomType.id}`, kind: 'group', roomType },
    ...roomType.plans.map((item) => ({
        key: `row-${roomType.id}-${item.id}`,
        kind: 'row',
        roomType,
        plan: item,
    })),
]) as CalendarRow[];

test('a drag down or up picks the plans on its way, top first, and passes over Day use', () => {
    expect(pickedPlans(rows, 1, 1)).toEqual([1]);
    expect(pickedPlans(rows, 1, 4)).toEqual([1, 2, 4]);
    expect(pickedPlans(rows, 4, 2)).toEqual([2, 4]);
});

test('a drag stays inside its room type', () => {
    expect(pickedPlans(rows, 4, 99)).toEqual([4]);
    expect(pickedPlans(rows, 2, -5)).toEqual([1, 2]);
    expect(pickedPlans(rows, 6, 0)).toEqual([1]);
});

test('the sheet lists the plans of the room type without Day use, with the first night price', () => {
    expect(
        rangePlansOf(garden, '2026-12-24').map((item) => [
            item.id,
            item.isPackage,
            item.firstPrice,
        ]),
    ).toEqual([
        [1, false, '200.00'],
        [2, true, '200.00'],
        [4, false, '200.00'],
    ]);
    expect(rangePlansOf(garden, '2026-12-25')[0].firstPrice).toBeNull();
    expect(rangePlansOf(undefined, '2026-12-24')).toEqual([]);
});
