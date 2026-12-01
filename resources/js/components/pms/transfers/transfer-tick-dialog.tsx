import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { setTick } from '@/routes/transfers';

type Row = App.Data.Transfers.TransferRunRowData;

/** "arrived" for Transfer in, "left" for Transfer out: the word of the tick. */
export function transferTickWord(direction: string): string {
    return direction === 'out' ? 'left' : 'arrived';
}

/**
 * Asks before the tick of one Transfers row changes: "Mark 102 · Tan Wei Ling as arrived?", or "as not arrived?" for
 * Undo, as on Boat Trips. Confirming saves it with `transfers.set-tick`.
 * See docs/24-transportation/09-transfers-page.md#tick-and-note.
 */
export function TransferTickDialog({
    ask,
    onClose,
}: {
    /** The row and the state to set, or null when closed. */
    ask: { row: Row; ticked: boolean } | null;
    onClose: () => void;
}) {
    const [saving, setSaving] = useState(false);
    const word = transferTickWord(ask?.row.direction ?? 'in');
    const name =
        ask === null
            ? ''
            : `${ask.row.unit} · ${ask.row.guest ?? ask.row.reference}`;

    const save = () => {
        if (ask === null) {
            return;
        }

        router.put(
            setTick.url({ transfer: ask.row.id }),
            { ticked: ask.ticked },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => {
                    setSaving(false);
                    onClose();
                },
            },
        );
    };

    return (
        <AlertDialog
            open={ask !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Mark {name} as {ask?.ticked ? '' : 'not '}
                        {word}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {ask?.ticked
                            ? `This records who marked it and when. It does not check the guest ${ask.row.direction === 'out' ? 'out' : 'in'}.`
                            : 'This clears who marked it and when.'}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <Button
                        type="button"
                        disabled={saving}
                        focusableWhenDisabled
                        onClick={save}
                    >
                        {saving && <Spinner data-icon="inline-start" />}
                        {ask?.ticked ? `Mark ${word}` : `Mark not ${word}`}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
