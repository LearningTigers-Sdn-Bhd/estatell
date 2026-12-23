/** `percent` is signed: "-10" lowers the rate by 10%. */
export type TierRow = {
    occupancy_from: string;
    percent: string;
};

export const MIN_PERCENT = -90;
export const MAX_PERCENT = 300;

const PERCENT_STEP = 5;

/** The tiers a property can start from, which the user then edits. */
export const EXAMPLE_TIERS: TierRow[] = [
    { occupancy_from: '0', percent: '-10' },
    { occupancy_from: '30', percent: '0' },
    { occupancy_from: '70', percent: '15' },
    { occupancy_from: '90', percent: '30' },
];

export function toRows(tiers: App.Data.Rates.DynamicRateTierData[]): TierRow[] {
    return tiers.map((tier) => ({
        occupancy_from: String(tier.occupancyFrom),
        percent: String(Number(tier.percent)),
    }));
}

/** The number a field holds, or null while it is empty or not a number. */
export function numberOf(text: string): number | null {
    const value = text.trim() === '' ? NaN : Number(text);

    return Number.isNaN(value) ? null : value;
}

/** The next multiple of 5 up or down, inside the limits. */
export function stepPercent(percent: string, direction: 1 | -1): string {
    const steps = (numberOf(percent) ?? 0) / PERCENT_STEP;
    const next =
        (direction === 1 ? Math.floor(steps) + 1 : Math.ceil(steps) - 1) *
        PERCENT_STEP;

    return String(Math.min(MAX_PERCENT, Math.max(MIN_PERCENT, next)));
}

/**
 * The occupancy a row covers, up to the next higher tier, for example "70% to 89%". Null while the row or its start
 * is not a number yet, or two rows start at the same occupancy.
 */
export function tierRange(rows: TierRow[], index: number): string | null {
    const starts = rows.map((row) => numberOf(row.occupancy_from));
    const start = starts[index];

    if (
        start === null ||
        starts.filter((other) => other === start).length > 1
    ) {
        return null;
    }

    const next = Math.min(
        ...starts
            .filter((other) => other !== null && other > start)
            .map(Number),
    );

    if (next === Infinity) {
        return start >= 100 ? '100%' : `${start}% and above`;
    }

    return next - 1 === start ? `${start}%` : `${start}% to ${next - 1}%`;
}

export type TierStep = {
    from: number;
    /** Where the next step starts, or 100. */
    to: number;
    /** Signed percent. 0 is the saved rate. */
    percent: number;
};

/**
 * The whole scale from 0% to 100% occupancy as steps. Below the lowest tier the saved rate counts. A row that is not
 * filled in yet or is out of range is left out.
 */
export function tierSteps(rows: TierRow[]): TierStep[] {
    const starts = new Map<number, number>([[0, 0]]);

    for (const row of rows) {
        const from = numberOf(row.occupancy_from);
        const percent = numberOf(row.percent);

        if (from !== null && percent !== null && from >= 0 && from <= 100) {
            starts.set(from, percent);
        }
    }

    const sorted = [...starts].sort(([a], [b]) => a - b);

    return sorted.map(([from, percent], index) => ({
        from,
        to: sorted[index + 1]?.[0] ?? 100,
        percent,
    }));
}

/** The percent of the highest tier the occupancy reaches. 0 is the saved rate. */
export function percentAt(rows: TierRow[], occupancy: number): number {
    return (
        tierSteps(rows).findLast((step) => step.from <= occupancy)?.percent ?? 0
    );
}

/** The price after the percent, with the decimals of the saved price and rounded half up like the server. */
export function changedPrice(amount: string, percent: number): string {
    const decimals = amount.split('.')[1]?.length ?? 0;
    const units = Math.round(Number(amount) * 10 ** decimals);
    const factor = 10000 + Math.round(percent * 100);

    return (Math.round((units * factor) / 10000) / 10 ** decimals).toFixed(
        decimals,
    );
}

/** A percent as "+15%", "−10%" or "Saved rate". */
export function percentLabel(percent: number): string {
    return percent === 0
        ? 'Saved rate'
        : `${percent > 0 ? '+' : '−'}${Math.abs(percent)}%`;
}
