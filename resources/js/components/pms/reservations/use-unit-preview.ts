import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * Reads what a unit action form shows (the fee, the new total) from its read-only preview route when the form opens
 * and again whenever `body` changes. `delay` waits for typing to stop. `reload` asks again, for example after the
 * server refused with `fee_changed`. The preview is text for the user: the form never sends an amount back.
 *
 * When the server refuses the body as invalid (422, for example a price of "12."), the last good preview stays and
 * `errors` holds the messages by field, so the form can show them and hold back its submit.
 *
 * The last preview also stays while a new one loads. `isCurrent` is false until the answer for the present `body` is in,
 * so a form can hold back its submit and never save figures the user has not seen.
 */
export function useUnitPreview<T>(
    url: string,
    active: boolean,
    body: Record<string, string | number[]> = {},
    delay = 0,
): {
    preview: T | null;
    isCurrent: boolean;
    errors: Record<string, string>;
    reload: () => void;
} {
    const http = useHttp<Record<string, string | number[]>, T>({});
    const [preview, setPreview] = useState<{
        url: string;
        key: string;
        answer: T;
    } | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [attempt, setAttempt] = useState(0);
    const key = JSON.stringify(body);

    useEffect(() => {
        if (!active) {
            return;
        }

        let current = true;
        const timer = window.setTimeout(() => {
            http.transform(() => JSON.parse(key));
            // The url goes with each call: `useHttp` keeps the one from its first render.
            http.submit('post', url, {
                onError: (invalid) =>
                    current && setErrors(invalid as Record<string, string>),
            })
                .then((answer) => {
                    if (!current || answer === undefined) {
                        return;
                    }

                    setErrors({});
                    setPreview({ url, key, answer });
                })
                .catch(() => current && setPreview(null));
        }, delay);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The preview depends only on the url, the body and the attempt.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [active, url, key, attempt, delay]);

    return {
        // An answer for another url, for example another unit, is never shown.
        preview: preview?.url === url ? preview.answer : null,
        isCurrent: preview?.url === url && preview.key === key,
        errors,
        reload: () => setAttempt((count) => count + 1),
    };
}
