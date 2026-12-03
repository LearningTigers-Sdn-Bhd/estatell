import type { GridRow } from './fold-rows';

type Rate = App.Data.StayView.RatePriceRowData;

/** A row of nightly prices for one rate plan of one room type. It has no room, so the room code skips it. */
export type RatePlanRow = {
    key: string;
    kind: 'row';
    room: null;
    lane?: undefined;
    facility?: undefined;
    fold?: undefined;
    bedOnly?: undefined;
    sameUnitBelow?: undefined;
    ratePlan: {
        roomTypeId: number;
        roomTypeName: string;
        ratePlanId: number;
        ratePlanName: string;
        derived: boolean;
    };
};

/** The rows of the picked plans that sell a room type, in the picked order. */
export function ratePlanRows(
    rates: Rate[],
    roomTypeId: number,
    ratePlanIds: number[],
): RatePlanRow[] {
    return ratePlanIds.flatMap((ratePlanId) => {
        const rate = rates.find(
            (row) =>
                row.roomTypeId === roomTypeId && row.ratePlanId === ratePlanId,
        );

        return rate
            ? [
                  {
                      key: `rate-${roomTypeId}-${ratePlanId}`,
                      kind: 'row' as const,
                      room: null,
                      ratePlan: {
                          roomTypeId,
                          roomTypeName: rate.roomTypeName,
                          ratePlanId,
                          ratePlanName: rate.ratePlanName,
                          derived: rate.derived,
                      },
                  },
              ]
            : [];
    });
}

/**
 * With two or more plans picked, a row for each plan under each open room type heading, before its rooms. A folded
 * heading hides them. With one plan the heading shows the price itself, so no row is added.
 * See docs/18-front-desk/07-timeline-editing.md#several-plans.
 */
export function withRatePlanRows(
    rows: GridRow[],
    rates: Rate[],
    ratePlanIds: number[],
): (GridRow | RatePlanRow)[] {
    if (ratePlanIds.length < 2) {
        return rows;
    }

    return rows.flatMap((row) =>
        row.kind === 'group' && row.roomTypeId !== null && !row.collapsed
            ? [row, ...ratePlanRows(rates, row.roomTypeId, ratePlanIds)]
            : [row],
    );
}
