import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from '@/components/ui/toast';

type Options<T> = {
    /**
     * The local copy stays the truth, for a text someone is typing: the server copy never replaces it, and a refused
     * change stays in the field. `onRefused` gets the reasons in place of the toast.
     */
    keepLocal?: {
        onSaved: (value: T) => void;
        onRefused: (errors: Record<string, string>) => void;
    };
    /** The props to reload after a save. All of them by default. */
    only?: string[];
};

type ChangeOptions = {
    /** Milliseconds to wait for more changes before saving. 0 saves now, for example on blur. */
    delay?: number;
};

/**
 * A form with no Save button: each change saves by itself 300 ms after the last one, so a burst of clicks is one
 * request. While saves are pending the form shows the local copy; once every change is saved the server copy is the
 * truth again, so a refused change snaps back. A validation error shows an error toast.
 *
 * With `keepLocal` the local copy is never replaced, and `flush` saves a waiting change now.
 *
 * `draft` updates the local copy without saving, for a text field that saves on blur.
 */
export function useAutoSave<T>(
    server: T,
    save: (value: T) => { url: string; data: Record<string, unknown> },
    { keepLocal, only }: Options<T> = {},
) {
    const [value, setValue] = useState(server);
    const [saving, setSaving] = useState(false);
    // True from a change until it is saved, so the wait before the request counts too.
    const [pending, setPending] = useState(false);
    // True when the last change was not saved.
    const [refused, setRefused] = useState(false);
    const lastSaved = useRef(server);
    const isRefused = useRef(false);
    const send = useRef<() => void>(undefined);
    const waiting = useRef<((saved: boolean) => void)[]>([]);
    // Bumped when a save finishes, so the effect below re-reads the server copy.
    const [settled, setSettled] = useState(0);
    // Counts changes. A save is current only if no change came after it was sent.
    const changes = useRef(0);
    const saved = useRef(0);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    const keepsLocal = keepLocal !== undefined;

    useEffect(() => {
        if (keepsLocal || changes.current !== saved.current) {
            return;
        }

        setValue(server);
    }, [server, settled, keepsLocal]);

    useEffect(() => () => clearTimeout(timer.current), []);

    const change = (next: T, { delay = 300 }: ChangeOptions = {}) => {
        // Nothing to save: no save is pending and the value is the server copy, for example a blur with no edit.
        if (
            changes.current === saved.current &&
            !isRefused.current &&
            JSON.stringify(next) ===
                JSON.stringify(keepsLocal ? lastSaved.current : server)
        ) {
            setValue(next);

            return;
        }

        const current = ++changes.current;

        setValue(next);
        setPending(true);
        clearTimeout(timer.current);
        send.current = () => {
            clearTimeout(timer.current);
            send.current = undefined;

            let succeeded = false;
            const { url, data } = save(next);

            setSaving(true);
            router.put(url, data as never, {
                preserveScroll: true,
                preserveState: true,
                ...(only ? { only } : {}),
                onSuccess: () => {
                    succeeded = true;
                    lastSaved.current = next;
                    keepLocal?.onSaved(next);
                },
                onError: (errors) => {
                    if (keepLocal) {
                        keepLocal.onRefused(errors);

                        return;
                    }

                    toast.add({
                        title: 'The change could not be saved. Check the fields and try again.',
                        type: 'error',
                    });
                },
                onFinish: () => {
                    saved.current = Math.max(saved.current, current);
                    setSaving(changes.current !== saved.current);
                    setSettled((count) => count + 1);

                    if (changes.current !== current) {
                        return;
                    }

                    isRefused.current = !succeeded;
                    setRefused(!succeeded);
                    setPending(false);
                    waiting.current
                        .splice(0)
                        .forEach((resolve) => resolve(succeeded));
                },
            });
        };
        timer.current = setTimeout(() => send.current?.(), delay);
    };

    /** Saves a waiting change now. Resolves to false when the last change was not saved. */
    const flush = (): Promise<boolean> => {
        if (changes.current === saved.current) {
            return Promise.resolve(!isRefused.current);
        }

        return new Promise((resolve) => {
            waiting.current.push(resolve);
            send.current?.();
        });
    };

    /** Starts again from a fresh server copy, for example another language. Drops a waiting change. */
    const reset = (next: T) => {
        clearTimeout(timer.current);
        send.current = undefined;
        saved.current = changes.current;
        lastSaved.current = next;
        isRefused.current = false;
        setValue(next);
        setPending(false);
        setRefused(false);
    };

    return {
        value,
        change,
        flush,
        reset,
        draft: setValue,
        saving,
        pending,
        refused,
    };
}
