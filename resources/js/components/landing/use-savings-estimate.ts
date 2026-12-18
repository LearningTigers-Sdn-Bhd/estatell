import { useState } from 'react';

/** The slider limits and the OTA commission range the savings calculator compares against. */
export const savingsLimits = {
    revenue: { min: 10_000, max: 500_000, step: 10_000 },
    share: { min: 5, max: 50, step: 5 },
    commission: { low: 0.18, high: 0.25 },
} as const;

/**
 * The OTA commission kept when `share`% of the monthly OTA revenue moves to direct bookings, at 18–25% commission.
 * Direct channel fees are not taken off: the calculator says so in its fine print.
 */
export function estimateSavings(revenue: number, share: number) {
    const moved = revenue * (share / 100);

    return {
        moved,
        saveLow: moved * savingsLimits.commission.low,
        saveHigh: moved * savingsLimits.commission.high,
    };
}

/** The calculator state: the two slider values and the estimate from them. Every calculator design uses this, so the numbers match. */
export function useSavingsEstimate(defaultRevenue = 100_000) {
    const [revenue, setRevenue] = useState(defaultRevenue);
    const [share, setShare] = useState(20);

    return {
        revenue,
        setRevenue,
        share,
        setShare,
        ...estimateSavings(revenue, share),
    };
}
