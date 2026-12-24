type Row = App.Data.StayView.RatePriceRowData;
type Day = App.Data.StayView.DateRateData;

/**
 * The rate plans the rate row shows. `ratePlanIds` lists every picked plan in the property's order; `ratePlanId` is
 * the first, the plan a single price shows. A choice saved before several plans could be picked has only `ratePlanId`.
 */
export type RateChoice = {
    ratePlanId: number | null;
    ratePlanIds?: number[];
};

/** The rate plans that have a nightly rate, once each, in the property's order. */
export function planChoices(rates: Row[]): { id: number; name: string }[] {
    const seen = new Map<number, string>();

    rates.forEach((row) => {
        if (!seen.has(row.ratePlanId)) {
            seen.set(row.ratePlanId, row.ratePlanName);
        }
    });

    return [...seen].map(([id, name]) => ({ id, name }));
}

/** Keep the saved plans that still exist, in the property's order, and fall back to the first plan. */
export function resolveChoice(
    rates: Row[],
    saved: RateChoice,
): Required<RateChoice> {
    const plans = planChoices(rates);
    const wanted =
        saved.ratePlanIds ??
        (saved.ratePlanId === null ? [] : [saved.ratePlanId]);
    const kept = plans
        .filter((plan) => wanted.includes(plan.id))
        .map((plan) => plan.id);
    const ratePlanIds =
        kept.length > 0 ? kept : plans.length > 0 ? [plans[0].id] : [];

    return { ratePlanId: ratePlanIds[0] ?? null, ratePlanIds };
}

/** Why no price shows while `mixesRoomTypes` is true. */
export const MIXED_ROOM_TYPES_HINT =
    'Several room types are on screen, so no one price fits. Group by Room type to see and edit rates.';

/** Whether the rooms on screen are of several room types with no heading for each, so no price is right for all. */
export function mixesRoomTypes(
    rooms: Pick<App.Data.StayView.RoomRowData, 'roomTypeId'>[],
    groupBy: App.Data.StayView.StayViewFiltersData['groupBy'],
): boolean {
    return (
        groupBy !== 'room_type' &&
        new Set(rooms.map((room) => room.roomTypeId)).size > 1
    );
}

/** Picks or unpicks a plan. The last picked plan stays, so the row always shows prices. */
export function togglePlan(
    rates: Row[],
    choice: RateChoice,
    ratePlanId: number,
): Required<RateChoice> {
    const current = resolveChoice(rates, choice).ratePlanIds;
    const next = current.includes(ratePlanId)
        ? current.filter((id) => id !== ratePlanId)
        : [...current, ratePlanId];

    return next.length === 0
        ? resolveChoice(rates, choice)
        : resolveChoice(rates, { ratePlanId: null, ratePlanIds: next });
}

/** The prices of the chosen plan by room type, then by date. A room type that does not sell the plan has none. */
export function pricesByRoomType(
    rates: Row[],
    choice: RateChoice,
): Map<number, Map<string, Day>> {
    return new Map(
        rates
            .filter((row) => row.ratePlanId === choice.ratePlanId)
            .map((row) => [
                row.roomTypeId,
                new Map(row.days.map((day) => [day.date, day])),
            ]),
    );
}

/** What a derived plan follows: the plan, its price that night (when it sells the room type), and the change. */
export type PlanFollows = {
    name: string;
    amount: string | null;
    derivation: App.Enums.RateDerivation | null;
    /** Signed: a negative value lowers the followed plan's price. */
    value: string | null;
};

export type PlanOnDate = {
    id: number;
    name: string;
    derived: boolean;
    follows: PlanFollows | null;
    day: Day | undefined;
};

/** The price guests pay now: the dynamic rate when the occupancy changes the saved one. */
function currentAmount(day: Day | undefined): string | null {
    return day?.dynamicAmount ?? day?.amount ?? null;
}

/** The price of every plan that sells a room type on one date, in the property's order. */
export function plansOnDate(
    rates: Row[],
    roomTypeId: number,
    date: string,
): PlanOnDate[] {
    const rows = rates.filter((row) => row.roomTypeId === roomTypeId);
    const dayOf = (row: Row | undefined) =>
        row?.days.find((day) => day.date === date);

    return rows.map((row) => ({
        id: row.ratePlanId,
        name: row.ratePlanName,
        derived: row.derived,
        follows:
            row.derived && row.followsName !== null
                ? {
                      name: row.followsName,
                      amount: currentAmount(
                          dayOf(
                              rows.find(
                                  (parent) =>
                                      parent.ratePlanId === row.followsId,
                              ),
                          ),
                      ),
                      derivation: row.derivation,
                      value: row.derivationValue,
                  }
                : null,
        day: dayOf(row),
    }));
}
