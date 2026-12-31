import { expect, test } from 'vite-plus/test';
import {
    mixesRoomTypes,
    planChoices,
    plansOnDate,
    pricesByRoomType,
    resolveChoice,
    togglePlan,
} from './nightly-rate';
import { followsText } from './nightly-rate-row';

const row = (
    roomTypeId: number,
    ratePlanId: number,
    days: App.Data.StayView.DateRateData[] = [],
) => ({
    roomTypeId,
    roomTypeName: `Type ${roomTypeId}`,
    ratePlanId,
    ratePlanName: `Plan ${ratePlanId}`,
    pricingBasis: 'per_room' as const,
    derived: false,
    followsId: null,
    followsName: null,
    derivation: null,
    derivationValue: null,
    days,
});

const rates = [
    row(1, 10, [
        {
            date: '2026-10-14',
            amount: '240.00',
            closed: false,
            dynamicAmount: null,
        },
    ]),
    row(1, 11),
    row(2, 10, [
        {
            date: '2026-10-14',
            amount: '300.00',
            closed: true,
            dynamicAmount: null,
        },
    ]),
];

test('no price fits several room types without a heading for each', () => {
    const mixed = [{ roomTypeId: 1 }, { roomTypeId: 2 }];

    expect(mixesRoomTypes(mixed, 'none')).toBe(true);
    expect(mixesRoomTypes(mixed, 'room_type')).toBe(false);
    expect(mixesRoomTypes([{ roomTypeId: 1 }, { roomTypeId: 1 }], 'none')).toBe(
        false,
    );
});

test('lists each plan once, in order', () => {
    expect(planChoices(rates).map((plan) => plan.id)).toEqual([10, 11]);
    expect(planChoices([])).toEqual([]);
});

test('keeps a saved plan and falls back to the first one', () => {
    expect(resolveChoice(rates, { ratePlanId: 11 })).toEqual({
        ratePlanId: 11,
        ratePlanIds: [11],
    });
    expect(resolveChoice(rates, { ratePlanId: null })).toEqual({
        ratePlanId: 10,
        ratePlanIds: [10],
    });
    expect(resolveChoice(rates, { ratePlanId: 99 })).toEqual({
        ratePlanId: 10,
        ratePlanIds: [10],
    });
    expect(resolveChoice([], { ratePlanId: 10 })).toEqual({
        ratePlanId: null,
        ratePlanIds: [],
    });
});

test('keeps several saved plans in the property order and drops the missing', () => {
    expect(
        resolveChoice(rates, { ratePlanId: 11, ratePlanIds: [11, 99, 10] }),
    ).toEqual({ ratePlanId: 10, ratePlanIds: [10, 11] });
});

test('picks and unpicks a plan, and keeps the last one', () => {
    expect(togglePlan(rates, { ratePlanId: 10 }, 11).ratePlanIds).toEqual([
        10, 11,
    ]);
    expect(
        togglePlan(rates, { ratePlanId: 10, ratePlanIds: [10, 11] }, 10)
            .ratePlanIds,
    ).toEqual([11]);
    expect(togglePlan(rates, { ratePlanId: 10 }, 10).ratePlanIds).toEqual([10]);
});

test('reads the prices of the chosen plan by room type and date', () => {
    const prices = pricesByRoomType(rates, { ratePlanId: 10 });

    expect(prices.get(1)?.get('2026-10-14')?.amount).toBe('240.00');
    expect(prices.get(2)?.get('2026-10-14')?.closed).toBe(true);
    expect(prices.get(1)?.get('2026-10-15')).toBeUndefined();
});

test('a room type that does not sell the plan has no prices', () => {
    const prices = pricesByRoomType(rates, { ratePlanId: 11 });

    expect(prices.has(1)).toBe(true);
    expect(prices.has(2)).toBe(false);
});

test('lists every plan of a room type on a date, with a price or none', () => {
    const plans = plansOnDate(rates, 1, '2026-10-14');

    expect(plans.map((plan) => plan.id)).toEqual([10, 11]);
    expect(plans[0].day?.amount).toBe('240.00');
    expect(plans[1].day).toBeUndefined();
    expect(plansOnDate(rates, 9, '2026-10-14')).toEqual([]);
});

test('plansOnDate tells what a derived plan follows and its price that night', () => {
    const rates = [
        row(1, 10, [
            {
                date: '2026-10-14',
                amount: '350.00',
                closed: false,
                dynamicAmount: null,
            },
        ]),
        {
            ...row(1, 11, [
                {
                    date: '2026-10-14',
                    amount: '315.00',
                    closed: false,
                    dynamicAmount: null,
                },
            ]),
            derived: true,
            followsId: 10,
            followsName: 'Plan 10',
            derivation: 'percent' as const,
            derivationValue: '-10.00',
        },
    ];

    const [parent, derived] = plansOnDate(rates, 1, '2026-10-14');

    expect(parent.follows).toBeNull();
    expect(derived.follows).toEqual({
        name: 'Plan 10',
        amount: '350.00',
        derivation: 'percent',
        value: '-10.00',
    });
    expect(plansOnDate(rates, 1, '2026-10-15')[1].follows?.amount).toBeNull();
});

test('followsText names the followed plan, its price and the change', () => {
    const currency = {
        code: 'MYR',
        decimals: 2,
    } as App.Data.Property.CurrencyData;
    const follows = {
        name: 'Half Board',
        amount: '350.00',
        derivation: 'percent' as const,
        value: '-10.00',
    };

    expect(followsText(follows, currency)).toBe('Follows Half Board: 350 −10%');
    expect(
        followsText(
            { ...follows, derivation: 'amount', value: '20.00' },
            currency,
        ),
    ).toBe('Follows Half Board: 350 +20');
    expect(followsText({ ...follows, amount: null }, currency)).toBe(
        'Follows Half Board −10%',
    );
});
