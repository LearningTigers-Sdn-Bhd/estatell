import { useCallback, useState } from 'react';
import type { CellValue } from './cell-values';
import { NO_FOLDS } from './fold-rows';
import type { Folds } from './fold-rows';
import type { TimelineLayout } from './row-label';

const KEY = 'estatell:stay-view:timeline';

type Preferences = {
    showRates: boolean;
    /** Whether a click on a price opens its edit sheet. Off by default; needs `rates.manage`. */
    editRates: boolean;
    showFacilities: boolean;
    /** Whether the filter row under the toolbar is open. */
    filtersOpen: boolean;
    /** What a folded row shows: bars, or the used or free count each night. */
    cellValue: CellValue;
    /** Which headings and rows are folded. */
    folds: Folds;
    /** Normal rows, or Compact one-line rows. */
    layout: TimelineLayout;
    /** Whether a room row shows its housekeeping and do-not-disturb icons. */
    showRoomStatus: boolean;
};

const DEFAULTS: Preferences = {
    showRates: true,
    editRates: false,
    showFacilities: true,
    filtersOpen: false,
    cellValue: 'bars',
    folds: NO_FOLDS,
    layout: 'normal',
    showRoomStatus: true,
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
 * What the Timeline View remembers in this browser: whether the rates show, whether prices can be edited, whether the
 * Facilities section shows, whether the filter row is open, the Cell value, which rows are folded, the layout and
 * whether the room status shows. The occupancy position and the default rate plan are saved for the property
 * (`timelineSettings`); a rate plan picked in the sheet lasts for the visit only.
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
