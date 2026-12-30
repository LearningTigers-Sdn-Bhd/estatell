import { Form } from '@inertiajs/react';
import { UserX } from 'lucide-react';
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
import { HeaderActionButton } from '@/components/pms/guests/header-action-button';
import { Button } from '@/components/ui/button';
import { Field, FieldDescription, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { joinNames } from '@/lib/join-names';
import { store } from '@/routes/guests/anonymize';

/**
 * The Archive button of the guest page and its confirmation.
 */
export function AnonymizeGuestDialog({
    guest,
    linkedProperties,
}: {
    guest: App.Data.Guests.GuestData;
    linkedProperties: string[];
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <HeaderActionButton
                label="Archive"
                icon={UserX}
                variant="destructive"
                onClick={() => setOpen(true)}
            />
            <ArchiveGuestDialog
                guest={{ ...guest, linkedProperties }}
                open={open}
                onOpenChange={setOpen}
            />
        </>
    );
}

/**
 * Confirms archiving a guest, and names the other properties that keep them. The button stays disabled until Confirm is typed, because this cannot be undone.
 */
export function ArchiveGuestDialog({
    guest,
    open,
    onOpenChange,
}: {
    guest: { id: number; fullName: string; linkedProperties: string[] };
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const setOpen = onOpenChange;
    const [typed, setTyped] = useState('');
    const confirmed = typed.trim() === 'Confirm';

    return (
        <AlertDialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setTyped('');
            }}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Archive {guest.fullName}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        The name, contact details, address, notes, tags and ID
                        documents with their scans are permanently deleted. The
                        record stays, so stays and payments keep their history.
                        This cannot be undone.
                    </AlertDialogDescription>
                    {guest.linkedProperties.length > 0 && (
                        <AlertDialogDescription>
                            {joinNames(guest.linkedProperties)} still{' '}
                            {guest.linkedProperties.length === 1
                                ? 'has'
                                : 'have'}{' '}
                            this guest. Archive the guest there too if you need
                            to. Notes shared from here are deleted there too.
                        </AlertDialogDescription>
                    )}
                </AlertDialogHeader>
                <Form
                    {...store.form({ guest: guest.id })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="flex flex-col gap-4"
                >
                    {({ processing }) => (
                        <>
                            <Field>
                                <FieldLabel htmlFor="anonymize-confirm">
                                    Type Confirm to continue
                                </FieldLabel>
                                <Input
                                    id="anonymize-confirm"
                                    value={typed}
                                    autoComplete="off"
                                    placeholder="Confirm"
                                    onChange={(event) =>
                                        setTyped(event.target.value)
                                    }
                                />
                                <FieldDescription>
                                    Type Confirm exactly.
                                </FieldDescription>
                            </Field>
                            <AlertDialogFooter>
                                <AlertDialogCancel>Cancel</AlertDialogCancel>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={!confirmed || processing}
                                    focusableWhenDisabled
                                >
                                    {processing && (
                                        <Spinner data-icon="inline-start" />
                                    )}
                                    Archive guest
                                </Button>
                            </AlertDialogFooter>
                        </>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}
