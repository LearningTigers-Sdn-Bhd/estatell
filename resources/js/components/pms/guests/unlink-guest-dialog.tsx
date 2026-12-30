import { Form, usePage } from '@inertiajs/react';
import { Unlink2 } from 'lucide-react';
import { useState } from 'react';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { joinNames } from '@/lib/join-names';
import { destroy } from '@/routes/guests/link';

/** Confirms taking this property's guest out of its link. */
export function UnlinkGuestDialog({
    guest,
    linkedProperties,
}: {
    guest: App.Data.Guests.GuestData;
    linkedProperties: string[];
}) {
    const [open, setOpen] = useState(false);
    const { property } = usePage().props;

    return (
        <AlertDialog open={open} onOpenChange={setOpen}>
            <AlertDialogTrigger render={<Button size="sm" variant="outline" />}>
                <Unlink2 data-icon="inline-start" />
                Unlink
            </AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Unlink {guest.fullName} from{' '}
                        {joinNames(linkedProperties)}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        Every property keeps the guest with the details it has
                        now. Later changes at {property?.name} stay there.
                        Details that linking replaced do not come back. Shared
                        notes and stays of the other properties no longer show.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    {...destroy.form({ guest: guest.id })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing }) => (
                        <AlertDialogFooter>
                            <AlertDialogCancel>Cancel</AlertDialogCancel>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                                focusableWhenDisabled
                            >
                                {processing && (
                                    <Spinner data-icon="inline-start" />
                                )}
                                Unlink
                            </Button>
                        </AlertDialogFooter>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}
