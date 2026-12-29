import { Form } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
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
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/admin/properties/document-prefix';

type Property = App.Data.Platform.AdminPropertyData;

/**
 * Admin only. Changes the prefix of the property's new document numbers. Issued documents keep theirs.
 */
export function EditDocumentPrefix({ property }: { property: Property }) {
    const [open, setOpen] = useState(false);
    const [prefix, setPrefix] = useState(property.documentPrefix ?? '');
    const year = String(new Date().getFullYear()).slice(-2);

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                setOpen(nextOpen);

                if (nextOpen) {
                    setPrefix(property.documentPrefix ?? '');
                }
            }}
        >
            <DialogTrigger
                render={
                    <Button
                        variant="ghost"
                        size="icon-xs"
                        aria-label="Edit document prefix"
                    />
                }
            >
                <Pencil />
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit document prefix</DialogTitle>
                    <DialogDescription>
                        New bookings, receipts and invoices of {property.name}{' '}
                        will use this prefix. Documents already issued keep
                        their numbers, and the running number continues.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...update.form(property.code)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="flex flex-col gap-6"
                >
                    {({ errors, processing }) => (
                        <>
                            <Field data-invalid={!!errors.document_prefix}>
                                <FieldLabel htmlFor="document_prefix">
                                    Document prefix
                                </FieldLabel>
                                <Input
                                    id="document_prefix"
                                    name="document_prefix"
                                    placeholder="e.g. GRH"
                                    autoComplete="off"
                                    maxLength={6}
                                    className="uppercase"
                                    value={prefix}
                                    aria-invalid={!!errors.document_prefix}
                                    onChange={(event) =>
                                        setPrefix(
                                            event.target.value.toUpperCase(),
                                        )
                                    }
                                />
                                <FieldDescription>
                                    2 to 6 letters or numbers. An invoice will
                                    look like{' '}
                                    <span className="whitespace-nowrap tabular-nums">
                                        {prefix || 'GRH'}-{year}700001
                                    </span>
                                    .
                                </FieldDescription>
                                <FieldError>
                                    {errors.document_prefix}
                                </FieldError>
                            </Field>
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
                                    Save prefix
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
