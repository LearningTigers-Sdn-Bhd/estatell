import { Form, useHttp } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import { useEffect, useEffectEvent, useRef, useState } from 'react';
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
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import { destroy } from '@/routes/settings/unit-owners';
import { message } from '@/routes/settings/unit-owners/login';

type UnitOwner = App.Data.UnitOwners.UnitOwnerRowData;

export function ArchiveUnitOwnerDialog({
    unitOwner,
    onClose,
}: {
    unitOwner: UnitOwner;
    onClose: () => void;
}) {
    return (
        <AlertDialog
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Archive {unitOwner.name}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        End their ownerships first. Archiving removes their
                        access to this property's unit owner portal.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    action={destroy({ unitOwner: unitOwner.id })}
                    options={{ only: ['owners'], preserveScroll: true }}
                    onSuccess={onClose}
                >
                    {({ processing }) => (
                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={processing}>
                                Cancel
                            </AlertDialogCancel>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                                focusableWhenDisabled
                            >
                                {processing && (
                                    <Spinner data-icon="inline-start" />
                                )}
                                Archive unit owner
                            </Button>
                        </AlertDialogFooter>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}

export function SignInMessageDialog({
    unitOwnerId,
    onClose,
}: {
    unitOwnerId: number;
    onClose: () => void;
}) {
    const http = useHttp<
        Record<string, never>,
        App.Data.Staff.TemporaryPasswordMessageData
    >(message({ unitOwner: unitOwnerId }), {});
    const [failed, setFailed] = useState(false);
    const requested = useRef(false);
    const loadMessage = useEffectEvent(() => {
        void http.submit().catch(() => setFailed(true));
    });

    useEffect(() => {
        if (!requested.current) {
            requested.current = true;
            loadMessage();
        }
    }, []);

    const text = http.response?.text ?? '';
    const loading = http.response === null && !failed;
    const [copiedText, copy] = useClipboard();
    const copied = text !== '' && copiedText === text;

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Sign-in message</DialogTitle>
                    <DialogDescription>
                        Send this message to the unit owner so they can sign in
                        and set their password.
                    </DialogDescription>
                </DialogHeader>
                {loading ? (
                    <div className="flex justify-center py-6">
                        <Spinner aria-label="Loading sign-in message" />
                    </div>
                ) : text ? (
                    <Textarea
                        readOnly
                        value={text}
                        rows={4}
                        aria-label="Sign-in message"
                        className="font-mono"
                    />
                ) : (
                    <p className="text-sm text-muted-foreground">
                        The sign-in message is unavailable.
                    </p>
                )}
                <DialogFooter>
                    <DialogClose render={<Button variant="outline" />}>
                        Close
                    </DialogClose>
                    {text && (
                        <Button onClick={() => void copy(text)}>
                            {copied ? (
                                <Check data-icon="inline-start" />
                            ) : (
                                <Copy data-icon="inline-start" />
                            )}
                            {copied ? 'Copied' : 'Copy message'}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
