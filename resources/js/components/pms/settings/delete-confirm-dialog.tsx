import { Form } from '@inertiajs/react';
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
import type { RouteFormDefinition } from '@/wayfinder';

/**
 * Confirms deleting one settings list row. `form` is the row's Wayfinder `destroy.form()`; nothing renders while it is
 * null.
 */
export function DeleteConfirmDialog({
    form,
    onClose,
    title,
    description,
    submitLabel,
}: {
    form: RouteFormDefinition<'post'> | null;
    onClose: () => void;
    title: string;
    description: string;
    submitLabel: string;
}) {
    return (
        <AlertDialog
            open={form !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <AlertDialogContent>
                {form && (
                    <Form
                        {...form}
                        options={{ preserveScroll: true }}
                        onSuccess={onClose}
                    >
                        {({ processing }) => (
                            <>
                                <AlertDialogHeader>
                                    <AlertDialogTitle>{title}</AlertDialogTitle>
                                    <AlertDialogDescription>
                                        {description}
                                    </AlertDialogDescription>
                                </AlertDialogHeader>
                                <AlertDialogFooter>
                                    <AlertDialogCancel>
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
                                        {submitLabel}
                                    </Button>
                                </AlertDialogFooter>
                            </>
                        )}
                    </Form>
                )}
            </AlertDialogContent>
        </AlertDialog>
    );
}
