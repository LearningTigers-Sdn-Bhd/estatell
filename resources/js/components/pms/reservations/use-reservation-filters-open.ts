import { useCallback, useState } from 'react';

const STORAGE_KEY = 'reservations.filtersOpen';

function stored(): boolean {
    try {
        return window.localStorage.getItem(STORAGE_KEY) === 'true';
    } catch {
        return false;
    }
}

/**
 * Whether the list's filter row is open. Closed by default and remembered in this browser, like the Timeline's filter
 * row. Storage can be blocked, so a failed read or write keeps the choice until the page closes.
 */
export function useReservationFiltersOpen(): [
    boolean,
    (open: boolean) => void,
] {
    const [open, setOpen] = useState<boolean>(stored);

    const change = useCallback((next: boolean) => {
        setOpen(next);

        try {
            window.localStorage.setItem(STORAGE_KEY, String(next));
        } catch {
            // The choice lasts until the page closes.
        }
    }, []);

    return [open, change];
}
