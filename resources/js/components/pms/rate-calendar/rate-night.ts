import type { EditingCell } from './rate-cell-sheet';

type SavedPrices = App.Data.Rates.RatePlanSavedPricesData;

/** The night to edit: one plan, one room type and one date (`Y-m-d`). */
export type RateNight = {
    ratePlanId: number;
    roomTypeId: number;
    date: string;
};

/** Monday is 1 and Sunday is 7. */
export function isoWeekdayOf(date: string): number {
    return ((new Date(`${date}T00:00:00Z`).getUTCDay() + 6) % 7) + 1;
}

/** The sheet's cell, from the night's saved prices. Null when the plan does not sell the room type. */
export function editingFromNight(
    saved: SavedPrices,
    target: RateNight,
): EditingCell | null {
    const roomType = saved.roomTypes.find(
        (type) => type.id === target.roomTypeId,
    );
    const plan = roomType?.plans.find((row) => row.id === target.ratePlanId);

    if (!roomType || !plan) {
        return null;
    }

    return {
        roomType,
        plan,
        cell: plan.cells.find((cell) => cell.date === target.date),
        target: {
            ...target,
            pricingBasis: plan.pricingBasis,
            isoWeekday: isoWeekdayOf(target.date),
        },
        staged: undefined,
    };
}
