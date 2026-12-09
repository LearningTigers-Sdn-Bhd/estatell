import {
    hasRestrictionChanges,
    restrictionsToPayload,
} from './restriction-choices';
import type {
    RestrictionChoices,
    RestrictionsPayload,
} from './restriction-choices';

type Row = App.Data.StayView.RatePriceRowData;

/** What the rate sheet opens on: one room type, the plan to start with, and the nights from `from` to `to`, both included. */
export type RateRange = {
    roomTypeId: number;
    ratePlanId: number;
    /** Every plan to start with, when a drag picked several. Left out for `ratePlanId` alone. */
    ratePlanIds?: number[];
    from: string;
    to: string;
};

/** A plan that sells the room type, as the sheet lists it. A derived plan follows another plan's price. */
export type RangePlan = {
    id: number;
    name: string;
    derived: boolean;
    followsName: string | null;
    /** The price on the first night of the range, for the placeholder. Null when it has none or is not loaded. */
    firstPrice: string | null;
};

/** The request of `rates.calendar.bulk.save` for one room type. */
export type RangePayload = {
    from: string;
    to: string;
    back: 'timeline';
    plans: {
        rate_plan_id: number;
        room_types: {
            room_type_id: number;
            days: { weekday: number; amount: string; occupancy: never[] }[];
        }[];
    }[];
    restrictions: RestrictionsPayload;
};

const WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

/** The plans that sell a room type, in the property's order, with their price on the first night. */
export function rangePlans(
    rates: Row[],
    roomTypeId: number,
    from: string,
): RangePlan[] {
    return rates
        .filter((row) => row.roomTypeId === roomTypeId)
        .map((row) => ({
            id: row.ratePlanId,
            name: row.ratePlanName,
            derived: row.derived,
            followsName: row.followsName,
            firstPrice:
                row.days.find((day) => day.date === from)?.amount ?? null,
        }));
}

/** The price typed for a plan that can take one, trimmed. A derived plan never sends a price. */
function priceOf(
    plan: RangePlan | undefined,
    prices: Record<number, string>,
): string {
    return plan && !plan.derived ? (prices[plan.id] ?? '').trim() : '';
}

/**
 * The picked plans to send: those with a price typed, and every picked plan when a restriction changes. Each sends
 * its price for every weekday, so every night of the range gets it. Prices by adults are not sent.
 */
export function rangePayload({
    range,
    planIds,
    plans,
    prices,
    restrictions,
}: {
    range: RateRange;
    planIds: number[];
    plans: RangePlan[];
    prices: Record<number, string>;
    restrictions: RestrictionChoices;
}): RangePayload {
    const restrictionsChange = hasRestrictionChanges(restrictions);

    return {
        from: range.from,
        to: range.to,
        back: 'timeline',
        plans: planIds
            .map((id) => {
                const amount = priceOf(
                    plans.find((plan) => plan.id === id),
                    prices,
                );

                return { id, amount };
            })
            .filter(({ amount }) => amount !== '' || restrictionsChange)
            .map(({ id, amount }) => ({
                rate_plan_id: id,
                room_types: [
                    {
                        room_type_id: range.roomTypeId,
                        days:
                            amount === ''
                                ? []
                                : WEEKDAYS.map((weekday) => ({
                                      weekday,
                                      amount,
                                      occupancy: [],
                                  })),
                    },
                ],
            })),
        restrictions: restrictionsToPayload(restrictions),
    };
}

/** Whether the sheet has something to save: dates and at least one plan with a price or a restriction change. */
export function canSaveRange(payload: RangePayload): boolean {
    return payload.from !== '' && payload.to !== '' && payload.plans.length > 0;
}

/** The nights from the first to the last, both included. */
export function nightsIn(from: string, to: string): number {
    if (!from || !to) {
        return 0;
    }

    return (
        Math.round(
            (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) /
                86_400_000,
        ) + 1
    );
}
