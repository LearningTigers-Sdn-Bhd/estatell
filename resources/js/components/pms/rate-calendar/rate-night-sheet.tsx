import { Link, router, useHttp } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from '@/components/ui/toast';
import { calendar } from '@/routes/rates';
import { changes, night } from '@/routes/rates/calendar';
import { buildCellChange } from './cell-form';
import type { PendingChange } from './pending-changes';
import { RateCellSheet } from './rate-cell-sheet';
import type { EditingCell } from './rate-cell-sheet';
import { editingFromNight } from './rate-night';
import type { RateNight } from './rate-night';

export type { RateNight } from './rate-night';

type SavedPrices = App.Data.Rates.RatePlanSavedPricesData;

/**
 * The rate calendar's edit sheet for one night, opened from somewhere other than the calendar (the Timeline's rate
 * row). It reads the night when it opens and saves it at once through `rates.calendar.changes`, reloading only
 * `reload`. See docs/18-front-desk/07-timeline-editing.md#rate-editing.
 */
export function RateNightSheet({
    target,
    currency,
    reload,
    onChannelManager = false,
    onClose,
}: {
    target: RateNight | null;
    currency: string;
    /** The props to reload after a save. */
    reload: string[];
    /** The property is on a channel manager, so a saved rate also goes to the OTAs. */
    onChannelManager?: boolean;
    onClose: () => void;
}) {
    const url =
        target === null
            ? ''
            : night.url(
                  { ratePlan: target.ratePlanId },
                  { query: { date: target.date } },
              );
    // The room type is not in the url (the night has every room type), but the sheet edits one, so a change of it
    // must load again too.
    const loadKey = target === null ? '' : `${url}#${target.roomTypeId}`;
    const http = useHttp<Record<string, never>, SavedPrices>({});
    const [editing, setEditing] = useState<EditingCell | null>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);

    useEffect(() => {
        setEditing(null);
        setErrors([]);

        if (target === null) {
            return;
        }

        let current = true;

        // The url is passed on each call: useHttp keeps the url of its first render.
        http.get(url)
            .then((saved) => {
                if (!current) {
                    return;
                }

                const cell = editingFromNight(saved, target);

                if (cell === null) {
                    toast.add({
                        title: 'This plan does not sell that room type any more. Reload the page.',
                        type: 'error',
                    });
                    onClose();

                    return;
                }

                setEditing(cell);
            })
            .catch(() => {
                if (current) {
                    toast.add({
                        title: 'The rate could not be loaded. Try again.',
                        type: 'error',
                    });
                    onClose();
                }
            });

        return () => {
            current = false;
        };
        // The request depends only on the url and the room type.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [loadKey]);

    const save = (change: PendingChange) => {
        router.put(
            changes.url(),
            {
                changes: [
                    buildCellChange(
                        change.target,
                        change.initial,
                        change.current,
                        change.ownPrice,
                        change.dayUse,
                    ),
                ],
            },
            {
                preserveScroll: true,
                preserveState: true,
                only: reload,
                onStart: () => {
                    setProcessing(true);
                    setErrors([]);
                },
                onFinish: () => setProcessing(false),
                onSuccess: onClose,
                // The same message can come for several fields: show it once.
                onError: (failed) =>
                    setErrors([...new Set(Object.values(failed))]),
            },
        );
    };

    return (
        <RateCellSheet
            editing={editing}
            currency={currency}
            onApply={save}
            onClose={onClose}
            saveNow={{
                processing,
                errors,
                note: onChannelManager
                    ? 'A plan linked to your channel manager also updates on your OTAs within a minute.'
                    : undefined,
            }}
            footnote={
                target && (
                    <Link
                        href={calendar.url(undefined, {
                            query: { from: target.date },
                        })}
                        className="text-sm text-primary underline-offset-4 hover:underline"
                    >
                        Open in rate calendar
                    </Link>
                )
            }
        />
    );
}
