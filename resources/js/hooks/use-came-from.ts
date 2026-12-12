import { usePage } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';
import { lastLeftPage, resolveCameFrom, saveCameFrom } from '@/lib/came-from';
import type { CameFrom } from '@/lib/came-from';

function sessionStore(): Storage | null {
    try {
        return typeof window === 'undefined' ? null : window.sessionStorage;
    } catch {
        return null;
    }
}

/**
 * The back arrow of a record page: the page staff opened the record from, kept while they move between its tabs
 * and pages under `base`, or `fallback` (the record's list) when there is none.
 */
export function useCameFrom(base: string, fallback: CameFrom): CameFrom {
    const { url } = usePage();

    // Each visit (a tab, a save) has its own URL, so the link is worked out once per visit. Render only reads.
    const { cameFrom, save } = useMemo(
        () => resolveCameFrom(sessionStore(), base, lastLeftPage(), fallback),
        // eslint-disable-next-line react-hooks/exhaustive-deps -- fallback is a new object each render.
        [base, url, fallback.href],
    );

    useEffect(() => {
        const store = sessionStore();

        if (store && save) {
            saveCameFrom(store, base, save);
        }
    }, [base, save]);

    return cameFrom;
}
