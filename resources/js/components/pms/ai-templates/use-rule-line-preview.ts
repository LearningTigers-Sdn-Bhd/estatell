import { useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { AiRulePayload } from '@/components/pms/ai-templates/ai-rule-payload';

/**
 * "The AI will read" while typing: asks the server for the line of the rule on screen 300 ms after it changes. The
 * server builds it with the same builder as the prompt, and saves nothing. Starts from the saved line, and a slow
 * answer to an older rule never replaces a newer one. See docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 */
export function useRuleLinePreview(
    url: string,
    rule: AiRulePayload | null,
    /** The rule as saved, with its line from the server. When the rule on screen still matches it, nothing is asked. */
    saved: { rule: AiRulePayload; line: string | null } | null,
): { line: string | null; updating: boolean } {
    const http = useHttp<
        { rule: AiRulePayload | null },
        { line: string | null }
    >({ rule: null });
    const key = rule === null ? null : JSON.stringify(rule);
    const [answer, setAnswer] = useState<{
        key: string | null;
        line: string | null;
    }>(() => ({
        key: saved === null ? null : JSON.stringify(saved.rule),
        line: saved?.line ?? null,
    }));

    useEffect(() => {
        if (key === null || key === answer.key) {
            return;
        }

        let current = true;
        const timer = window.setTimeout(() => {
            http.transform(() => ({ rule: JSON.parse(key) }));
            // The url goes with each call: `useHttp` keeps the one from its first render.
            http.submit('post', url)
                .then(
                    (response) =>
                        current &&
                        setAnswer({ key, line: response?.line ?? null }),
                )
                .catch(() => current && setAnswer({ key, line: null }));
        }, 300);

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The preview depends only on the url and the rule.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url, key]);

    return { line: answer.line, updating: key !== answer.key };
}
