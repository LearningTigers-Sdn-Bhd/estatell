import { Form } from '@inertiajs/react';
import { Ellipsis, Unlink } from 'lucide-react';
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
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { unlink } from '@/routes/ai-chats/contacts';

type Contact = App.Data.AiAssistant.AiContactData;

/** The ⋯ menu of a linked contact, with Unlink. */
export function ContactMenu({ contact }: { contact: Contact }) {
    const [unlinking, setUnlinking] = useState(false);

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger
                    render={<Button variant="outline" size="icon" />}
                    aria-label="Contact actions"
                >
                    <Ellipsis />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-auto min-w-48">
                    <DropdownMenuItem
                        variant="destructive"
                        onClick={() => setUnlinking(true)}
                    >
                        <Unlink />
                        Unlink…
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <AlertDialog open={unlinking} onOpenChange={setUnlinking}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Unlink from {contact.guestName}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            The chats stay. Only the link to the guest is
                            removed.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <Form
                        {...unlink.form({ contact: contact.id })}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setUnlinking(false)}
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
        </>
    );
}
