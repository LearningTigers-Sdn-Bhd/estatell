import { expect, test } from 'vite-plus/test';
import {
    canSaveRange,
    fixedPriceReason,
    nightsIn,
    rangePayload,
    rangePlans,
} from './rate-range';
import type { RangePlan } from './rate-range';
import { emptyRestrictionChoices } from './restriction-choices';

const range = {
    roomTypeId: 5,
    ratePlanId: 1,
    from: '2026-12-10',
    to: '2026-12-12',
};

const plans: RangePlan[] = [
    {
        id: 1,
        name: 'Walk-in',
        pricingBasis: 'per_room',
        derived: false,
        followsName: null,
        firstPrice: '200.00',
    },
    {
        id: 2,
        name: 'Booking.com',
        pricingBasis: 'per_room',
        derived: false,
        followsName: null,
        firstPrice: null,
    },
    {
        id: 3,
        name: 'Half Board',
        pricingBasis: 'per_room',
        derived: true,
        followsName: 'Walk-in',
        firstPrice: '250.00',
    },
];

function row(
    roomTypeId: number,
    ratePlanId: number,
    amount: string | null,
): App.Data.StayView.RatePriceRowData {
    return {
        roomTypeId,
        roomTypeName: 'Deluxe',
        ratePlanId,
        ratePlanName: `Plan ${ratePlanId}`,
        pricingBasis: 'per_room',
        derived: false,
        followsId: null,
        followsName: null,
        derivation: null,
        derivationValue: null,
        days: [
            { date: '2026-12-10', amount, closed: false, dynamicAmount: null },
        ],
    };
}

test('lists the plans of one room type with their first night price', () => {
    const listed = rangePlans(
        [row(5, 1, '200.00'), row(6, 1, '90.00'), row(5, 2, null)],
        5,
        '2026-12-10',
    );

    expect(listed.map((plan) => [plan.id, plan.firstPrice])).toEqual([
        [1, '200.00'],
        [2, null],
    ]);
});

test('each plan sends its own price for every weekday of the range', () => {
    const payload = rangePayload({
        shownBases: { 1: 'per_room' },
        back: 'timeline',
        range,
        planIds: [1, 2],
        plans,
        prices: { 1: '210', 2: ' 230.50 ' },
        restrictions: emptyRestrictionChoices(),
    });

    expect(payload.from).toBe('2026-12-10');
    expect(payload.to).toBe('2026-12-12');
    expect(payload.back).toBe('timeline');
    expect(payload.plans.map((plan) => plan.rate_plan_id)).toEqual([1, 2]);
    expect(payload.plans[1].room_types[0].room_type_id).toBe(5);
    expect(payload.plans[1].room_types[0].days).toHaveLength(7);
    expect(payload.plans[1].room_types[0].days[0]).toEqual({
        weekday: 1,
        amount: '230.50',
        occupancy: [],
    });
    expect(canSaveRange(payload)).toBe(true);
});

test('a plan with no price is left out unless a restriction changes', () => {
    const priceOnly = rangePayload({
        shownBases: { 1: 'per_room' },
        back: 'timeline',
        range,
        planIds: [1, 2],
        plans,
        prices: { 1: '210' },
        restrictions: emptyRestrictionChoices(),
    });

    expect(priceOnly.plans.map((plan) => plan.rate_plan_id)).toEqual([1]);

    const withStopSell = rangePayload({
        shownBases: { 1: 'per_room' },
        back: 'timeline',
        range,
        planIds: [1, 2],
        plans,
        prices: { 1: '210' },
        restrictions: { ...emptyRestrictionChoices(), stopSell: 'on' },
    });

    expect(withStopSell.plans.map((plan) => plan.rate_plan_id)).toEqual([1, 2]);
    expect(withStopSell.plans[1].room_types[0].days).toEqual([]);
    expect(withStopSell.restrictions).toEqual({ stop_sell: true });
});

test('a derived plan never sends a price', () => {
    const payload = rangePayload({
        shownBases: { 1: 'per_room' },
        back: 'timeline',
        range,
        planIds: [3],
        plans,
        prices: { 3: '300' },
        restrictions: emptyRestrictionChoices(),
    });

    expect(payload.plans).toEqual([]);
    expect(canSaveRange(payload)).toBe(false);
});

test('nothing to save without dates', () => {
    const payload = rangePayload({
        shownBases: { 1: 'per_room' },
        back: 'timeline',
        range: { ...range, to: '' },
        planIds: [1],
        plans,
        prices: { 1: '210' },
        restrictions: emptyRestrictionChoices(),
    });

    expect(canSaveRange(payload)).toBe(false);
});

test('counts the nights with both ends included', () => {
    expect(nightsIn('2026-12-10', '2026-12-12')).toBe(3);
    expect(nightsIn('2026-12-31', '2027-01-01')).toBe(2);
    expect(nightsIn('2026-12-10', '')).toBe(0);
});

test('a package keeps its price and takes only restrictions', () => {
    const packagePlan: RangePlan = {
        id: 4,
        name: 'Dive Package',
        pricingBasis: 'per_room',
        derived: false,
        followsName: null,
        isPackage: true,
        firstPrice: '750.00',
    };
    const send = (restrictions = emptyRestrictionChoices()) =>
        rangePayload({
            shownBases: { 1: 'per_room' },
            back: 'calendar',
            range,
            planIds: [4],
            plans: [packagePlan],
            prices: { 4: '500' },
            restrictions,
        });

    expect(fixedPriceReason(packagePlan)).toBe(
        'Package price is set in Settings',
    );
    expect(send().plans).toEqual([]);
    expect(
        send({ ...emptyRestrictionChoices(), stopSell: 'on' }).plans,
    ).toEqual([
        { rate_plan_id: 4, room_types: [{ room_type_id: 5, days: [] }] },
    ]);
    expect(send().back).toBe('calendar');
});
