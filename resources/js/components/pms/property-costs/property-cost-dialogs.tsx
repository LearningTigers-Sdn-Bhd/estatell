import { Form, useForm } from '@inertiajs/react';
import { FormError } from '@/components/pms/form-error';
import { FormOverlay } from '@/components/pms/form-overlay';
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
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { destroy, stop } from '@/routes/finance/property-costs';

type Cost = App.Data.OwnerStatements.PropertyCostRowData;

export function StopPropertyCostDialog({
    cost,
    month,
    onClose,
}: {
    cost: Cost;
    month: string;
    onClose: () => void;
}) {
    const starts = cost.startsOn.slice(0, 7);
    const form = useForm({ month: month < starts ? starts : month });

    return (
        <FormOverlay
            variant="dialog"
            size="sm"
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
            title="Stop repeating"
            description={`${cost.name} will apply through the last day of the month you choose.`}
            errors={form.errors}
            submitLabel="Stop repeating"
            processing={form.processing}
            onSubmit={() =>
                form.submit(stop({ propertyCost: cost.id }), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <Field data-invalid={!!form.errors.month}>
                <FieldLabel htmlFor="property-cost-stop-month">
                    Last month
                </FieldLabel>
                <Input
                    id="property-cost-stop-month"
                    name="month"
                    type="month"
                    required
                    min={starts}
                    placeholder="YYYY-MM"
                    value={form.data.month}
                    aria-invalid={!!form.errors.month}
                    onChange={(event) =>
                        form.setData('month', event.target.value)
                    }
                />
                <FieldError>{form.errors.month}</FieldError>
            </Field>
        </FormOverlay>
    );
}

export function ArchivePropertyCostDialog({
    cost,
    onClose,
}: {
    cost: Cost;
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
                    <AlertDialogTitle>Archive {cost.name}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        Archived costs are excluded from statement calculations.
                        Issued statements keep their original figures.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    action={destroy({ propertyCost: cost.id })}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                >
                    {({ errors, processing }) => (
                        <>
                            <FormError errors={errors} />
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
                                    Archive cost
                                </Button>
                            </AlertDialogFooter>
                        </>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}
