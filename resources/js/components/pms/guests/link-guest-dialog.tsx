import { Form, usePage } from '@inertiajs/react';
import { Link2 } from 'lucide-react';
import { useState } from 'react';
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
import { FieldLegend, FieldSet } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/guests/link';

/**
 * Links the guest with the same person's guest at another property. Where the two differ, staff choose which value both
 * properties keep; this property's value is chosen at first.
 */
export function LinkGuestDialog({
    guest,
    suggestion,
}: {
    guest: App.Data.Guests.GuestData;
    suggestion: App.Data.Guests.GuestLinkSuggestionData;
}) {
    const [open, setOpen] = useState(false);
    const { property } = usePage().props;
    const { differences } = suggestion;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger render={<Button size="sm" variant="outline" />}>
                <Link2 data-icon="inline-start" />
                Link
            </DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        Link {guest.fullName} with {suggestion.propertyName}?
                    </DialogTitle>
                    <DialogDescription>
                        Link them only if they are the same person. Later
                        changes are saved at both properties. Empty details are
                        filled from the other property, and each gets the ID
                        numbers it does not have.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...store.form({ guest: guest.id })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="flex min-h-0 flex-col gap-4"
                >
                    {({ processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="other_guest_id"
                                value={suggestion.id}
                            />
                            {differences.length > 0 && (
                                <div className="relative flex max-h-[50vh] flex-col gap-4 overflow-y-auto">
                                    <p className="text-sm">
                                        Choose what both properties keep. The
                                        other value is replaced, and Unlink does
                                        not bring it back.
                                    </p>
                                    {differences.map((difference) => (
                                        <FieldSet
                                            key={difference.detail}
                                            className="gap-2"
                                        >
                                            <FieldLegend variant="label">
                                                {difference.label}
                                            </FieldLegend>
                                            <RadioGroup
                                                name={`choices[${difference.detail}]`}
                                                defaultValue="here"
                                                aria-label={difference.label}
                                                className="sm:grid-cols-2"
                                            >
                                                {(
                                                    [
                                                        [
                                                            'here',
                                                            difference.here,
                                                            property?.name,
                                                        ],
                                                        [
                                                            'there',
                                                            difference.there,
                                                            suggestion.propertyName,
                                                        ],
                                                    ] as const
                                                ).map(([value, text, name]) => {
                                                    const id = `link-${suggestion.id}-${difference.detail}-${value}`;

                                                    return (
                                                        <Label
                                                            key={value}
                                                            htmlFor={id}
                                                            className="items-start gap-2 rounded-lg border p-3 font-normal has-data-checked:border-primary"
                                                        >
                                                            <RadioGroupItem
                                                                id={id}
                                                                value={value}
                                                            />
                                                            <span className="flex min-w-0 flex-col gap-1">
                                                                <span className="break-words">
                                                                    {text}
                                                                </span>
                                                                <span className="text-xs text-muted-foreground">
                                                                    {name}
                                                                </span>
                                                            </span>
                                                        </Label>
                                                    );
                                                })}
                                            </RadioGroup>
                                        </FieldSet>
                                    ))}
                                </div>
                            )}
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
                                    Link guests
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
