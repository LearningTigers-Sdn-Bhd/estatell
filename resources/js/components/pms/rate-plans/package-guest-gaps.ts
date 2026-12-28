import { formatDate } from '@/components/pms/date-text';

/**
 * The Pricing rules warning of a package: the guest counts that have no price on dates that do have one. It only warns;
 * the server decides the price. See docs/09-packages/02-package-prices.md#pax-tiers.
 */

/** The most guests a price row can hold (`PackagePricingRequest`). */
const MOST_GUESTS = 99;

type PriceRow = {
    arrival_from: string;
    arrival_to: string;
    /** Empty for no fewest. */
    min_pax: string;
    /** Empty for no most. */
    max_pax: string;
};

type GuestRange = { min: number; max: number };

/** Dates with the same priced ranges, both ends counted, and what to say about them (null for no gap). */
type Period = { from: string; to: string; gaps: string | null };

/**
 * One sentence for each run of arrival dates with a gap. The dates are named only when the gaps are not the same on
 * every priced date. Rows without both dates are left out, as staff are still filling them in.
 */
export function packageGuestGaps(rows: PriceRow[]): string[] {
    const periods = pricedPeriods(
        rows.filter(
            (row) =>
                row.arrival_from !== '' &&
                row.arrival_to !== '' &&
                row.arrival_from <= row.arrival_to,
        ),
    );
    const first = periods[0]?.gaps ?? null;

    if (periods.every((period) => period.gaps === first)) {
        return first === null ? [] : [`Bookings for ${first} no price.`];
    }

    return periods.flatMap(({ from, to, gaps }) =>
        gaps === null
            ? []
            : [
                  `Arrivals ${formatDate(from)} – ${formatDate(to)}: bookings for ${gaps} no price.`,
              ],
    );
}

/** Cuts the priced dates where a row starts or ends, then joins neighbours with the same gaps. */
function pricedPeriods(rows: PriceRow[]): Period[] {
    const starts = [
        ...new Set(
            rows.flatMap((row) => [row.arrival_from, addDay(row.arrival_to)]),
        ),
    ].sort();
    const periods: Period[] = [];

    starts.slice(0, -1).forEach((from, index) => {
        const next = starts[index + 1];
        const covering = rows.filter(
            (row) => row.arrival_from <= from && row.arrival_to >= from,
        );

        if (covering.length === 0) {
            return;
        }

        const to = addDay(next, -1);
        const gaps = gapText(covering);
        const last = periods.at(-1);

        if (last && last.gaps === gaps && addDay(last.to) === from) {
            last.to = to;
        } else {
            periods.push({ from, to, gaps });
        }
    });

    return periods;
}

/** "2 or more guests have", or "1 guest, or 9 or more guests, have"; null when every guest count has a price. */
function gapText(rows: PriceRow[]): string | null {
    const ranges = rows
        .map((row): GuestRange => ({
            min: row.min_pax === '' ? 1 : Number(row.min_pax),
            max: row.max_pax === '' ? Infinity : Number(row.max_pax),
        }))
        .sort((a, b) => a.min - b.min);
    const gaps: string[] = [];
    let next = 1;

    for (const { min, max } of ranges) {
        if (min > next) {
            gaps.push(guests(next, min - 1));
        }

        next = Math.max(next, max + 1);
    }

    if (next <= MOST_GUESTS) {
        gaps.push(`${next} or more guests`);
    }

    if (gaps.length === 0) {
        return null;
    }

    return gaps.length === 1
        ? `${gaps[0]} have`
        : `${gaps.slice(0, -1).join(', ')}, or ${gaps.at(-1)}, have`;
}

function guests(min: number, max: number): string {
    if (min === max) {
        return min === 1 ? '1 guest' : `${min} guests`;
    }

    return `${min}–${max} guests`;
}

function addDay(date: string, days = 1): string {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day + days))
        .toISOString()
        .slice(0, 10);
}
