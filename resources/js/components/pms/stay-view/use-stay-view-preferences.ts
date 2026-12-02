import { useCallback, useState } from 'react';
import type { CellValue } from './cell-values';
import { NO_FOLDS } from './fold-rows';
import type { Folds } from './fold-rows';
import type { RateChoice } from './nightly-rate';

const KEY = 'estatell:stay-view:timeline';

type Preferences = {
    showRates: boolean;
    rateChoice: RateChoice;
    showFacilities: boolean;
    /** Whether the filter row under the toolbar is open. */
    filtersOpen: boolean;
    /** What a folded row shows: bars, or the used or free count each night. */
    cellValue: CellValue;
    /** Which headings and rows are folded. */
    folds: Folds;
};

const DEFAULTS: Preferences = {
    showRates: true,
    rateChoice: { ratePlanId: null },
    showFacilities: true,
    filtersOpen: false,
    cellValue: 'bars',
    folds: NO_FOLDS,
};

function read(): Preferences {
    try {
        const raw = window.localStorage.getItem(KEY);

        return raw === null
            ? DEFAULTS
            : { ...DEFAULTS, ...(JSON.parse(raw) as Partial<Preferences>) };
    } catch {
        return DEFAULTS;
    }
}

/**
 * What the Timeline View remembers in this browser: whether the rates show, which rate plan, whether the
 * Facilities section shows, whether the filter row is open, the Cell value and which rows are folded.
 * Storage can be blocked, so a failed read or write falls back to the defaults.
 */
export function useStayViewPreferences() {
    const [preferences, setPreferences] = useState<Preferences>(read);

    const update = useCallback((change: Partial<Preferences>) => {
        setPreferences((current) => {
            const next = { ...current, ...change };

            try {
                window.localStorage.setItem(KEY, JSON.stringify(next));
            } catch {
                // The choice lasts until the page closes.
            }

            return next;
        });
    }, []);

    return [preferences, update] as const;
}
