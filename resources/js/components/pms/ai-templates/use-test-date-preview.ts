import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';

type Preview = { written: string; hasFixedDate: boolean };

/**
 * What a text with date tokens says today, asked from the server 300 ms after it changes: `AiTestDates` is the one
 * writer of the dates. Returns null while nothing is known about the text on screen. A text with no digit has no date,
 * so it asks nothing. See docs/35-ai-assistant/08-ai-templates-admin.md#date-tokens.
 */
export function useTestDatePreview(url: string, text: string): Preview | null {
    const http = useHttp<{ text: string }, Preview>({ text: '' });
    const [answer, setAnswer] = useState<(Preview & { text: string }) | null>(
        null,
    );

    useEffect(() => {
        if (!/\d/.test(text)) {
            return;
        }

        let current = true;
        const timer = window.setTimeout(() => {
            http.transform(() => ({ text }));
            // The url goes with each call: `useHttp` keeps the one from its first render.
            http.submit('post', url)
                .then((preview) => current && setAnswer({ ...preview, text }))
                .catch(() => undefined);
        }, 300);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The preview depends only on the url and the text.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url, text]);

    return answer?.text === text ? answer : null;
}
