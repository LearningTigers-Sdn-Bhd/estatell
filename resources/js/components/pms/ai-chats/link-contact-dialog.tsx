import { Form } from '@inertiajs/react';
import { Link2 } from 'lucide-react';
import { useState } from 'react';
import { GuestPicker } from '@/components/pms/guest-picker';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    Field,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { link } from '@/routes/ai-chats/contacts';

type Guest = App.Data.Guests.GuestOptionData;

/** Links a chat contact to a guest. Guests with the same phone come first. */
export function LinkContactDialog({
    contactId,
    suggestions,
}: {
    contactId: number;
    suggestions: Guest[];
}) {
    const [open, setOpen] = useState(false);
    const [guest, setGuest] = useState<Guest | null>(null);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                setGuest(null);
            }}
        >
            <DialogTrigger render={<Button />}>
                <Link2 data-icon="inline-start" />
                Link to guest
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Link to guest</DialogTitle>
                    <DialogDescription>
                        Check with the guest first. A phone number alone does
                        not prove who they are.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...link.form({ contact: contactId })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="flex flex-col gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="guest_id"
                                value={guest?.id ?? ''}
                            />
                            <FieldGroup>
                                <Field data-invalid={!!errors.guest_id}>
                                    <FieldLabel htmlFor="contact-guest">
                                        Guest
                                    </FieldLabel>
                                    <GuestPicker
                                        id="contact-guest"
                                        value={guest}
                                        onChange={setGuest}
                                        suggestions={suggestions}
                                        invalid={!!errors.guest_id}
                                    />
                                    <FieldError>{errors.guest_id}</FieldError>
                                </Field>
                            </FieldGroup>
                            <DialogFooter>
                                <DialogClose
                                    render={<Button variant="outline" />}
                                >
                                    Cancel
                                </DialogClose>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    focusableWhenDisabled
                                >
                                    {processing && (
                                        <Spinner data-icon="inline-start" />
                                    )}
                                    Link
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
