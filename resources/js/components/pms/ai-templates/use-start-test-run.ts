import { router } from '@inertiajs/react';
import { useState } from 'react';
import { store } from '@/routes/admin/ai-templates/test-runs';

type Cases = { case?: number; group?: string; failed?: boolean };

/** Starts a run of all test cases, or of those asked for. `starting` is true until the server has queued them. */
export function useStartTestRun(templateId: number) {
    const [starting, setStarting] = useState(false);

    function start(cases: Cases = {}) {
        router.post(store.url(templateId), cases, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setStarting(true),
            onFinish: () => setStarting(false),
        });
    }

    return { start, starting };
}
