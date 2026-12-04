import { router } from '@inertiajs/react';
import type { VisitOptions } from '@inertiajs/core';
import { useCallback, useEffect, useRef, useState } from 'react';

export type UnsavedChangesGuard = {
    /** The blocked destination while the dialog is open, otherwise null. */
    target: string | null;
    /** Leave for the blocked destination without saving. Also used after a successful save. */
    proceed: () => void;
    /** Close the dialog and stay on the page. */
    stay: () => void;
    /** Visit a page that keeps the form (a mode switch), without the dialog. */
    visitWithout: (url: string, options?: VisitOptions) => void;
};

/**
 * Blocks in-app navigation while a form has unsaved changes and remembers where the user was going,
 * so a dialog can offer Cancel, Discard or Save. Also asks the browser to confirm a reload or tab close.
 * Prefetches, non-GET requests and visits to the current URL are never blocked. While a save is in flight the
 * browser is not asked either, so a save the server answers with a full page load (`Inertia::location`) leaves quietly.
 */
export function useUnsavedChanges(dirty: boolean): UnsavedChangesGuard {
    const [target, setTarget] = useState<string | null>(null);
    const bypass = useRef(false);
    const saving = useRef(false);

    useEffect(() => {
        if (!dirty) {
            return;
        }

        const removeBefore = router.on('before', (event) => {
            const visit = event.detail.visit;
            const here = window.location;

            if (
                bypass.current ||
                visit.prefetch ||
                visit.method !== 'get' ||
                (visit.url.pathname === here.pathname &&
                    visit.url.search === here.search)
            ) {
                return;
            }

            setTarget(visit.url.pathname + visit.url.search);

            return false;
        });
        const removeStart = router.on('start', (event) => {
            if (event.detail.visit.method !== 'get') {
                saving.current = true;
            }
        });
        const removeFinish = router.on('finish', (event) => {
            if (event.detail.visit.method !== 'get') {
                saving.current = false;
            }
        });
        const warn = (event: BeforeUnloadEvent) => {
            if (!saving.current) {
                event.preventDefault();
            }
        };

        window.addEventListener('beforeunload', warn);

        return () => {
            removeBefore();
            removeStart();
            removeFinish();
            window.removeEventListener('beforeunload', warn);
        };
    }, [dirty]);

    // A refused save from the dialog closes it, so the form errors behind it can be seen.
    useEffect(() => {
        if (target === null) {
            return;
        }

        return router.on('error', () => setTarget(null));
    }, [target]);

    const proceed = useCallback(() => {
        const destination = target;

        setTarget(null);

        if (destination === null) {
            return;
        }

        bypass.current = true;
        router.visit(destination, {
            onFinish: () => {
                bypass.current = false;
            },
        });
    }, [target]);

    const stay = useCallback(() => setTarget(null), []);

    const visitWithout = useCallback((url: string, options?: VisitOptions) => {
        bypass.current = true;
        router.visit(url, {
            ...options,
            onFinish: (visit) => {
                bypass.current = false;
                options?.onFinish?.(visit);
            },
        });
    }, []);

    return { target, proceed, stay, visitWithout };
}
