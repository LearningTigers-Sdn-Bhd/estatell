import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/settings/unit-owners';

type UnitOwner = App.Data.UnitOwners.UnitOwnerRowData;

export function UnitOwnerForm({
    unitOwner,
    onClose,
}: {
    unitOwner: UnitOwner | null;
    onClose: () => void;
}) {
    const form = useForm({
        name: unitOwner?.name ?? '',
        phone: unitOwner?.phone ?? '',
        notes: unitOwner?.notes ?? '',
        login_email: unitOwner?.loginEmail ?? '',
    });

    return (
        <FormOverlay
            variant="sheet"
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
            title={unitOwner ? 'Edit unit owner' : 'Add unit owner'}
            errors={form.errors}
            dirty={form.isDirty}
            submitLabel={unitOwner ? 'Save unit owner' : 'Add unit owner'}
            processing={form.processing}
            onSubmit={() =>
                form.submit(
                    unitOwner ? update({ unitOwner: unitOwner.id }) : store(),
                    {
                        only: ['owners'],
                        preserveScroll: true,
                        onSuccess: onClose,
                    },
                )
            }
        >
            <Field data-invalid={!!form.errors.name}>
                <FieldLabel htmlFor="unit-owner-name">Name</FieldLabel>
                <Input
                    id="unit-owner-name"
                    required
                    maxLength={120}
                    value={form.data.name}
                    aria-invalid={!!form.errors.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                />
                <FieldError>{form.errors.name}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.phone}>
                <FieldLabel htmlFor="unit-owner-phone">Phone</FieldLabel>
                <Input
                    id="unit-owner-phone"
                    type="tel"
                    maxLength={40}
                    value={form.data.phone}
                    aria-invalid={!!form.errors.phone}
                    onChange={(event) =>
                        form.setData('phone', event.target.value)
                    }
                />
                <FieldError>{form.errors.phone}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.notes}>
                <FieldLabel htmlFor="unit-owner-notes">Notes</FieldLabel>
                <Textarea
                    id="unit-owner-notes"
                    maxLength={500}
                    value={form.data.notes}
                    aria-invalid={!!form.errors.notes}
                    onChange={(event) =>
                        form.setData('notes', event.target.value)
                    }
                />
                <FieldError>{form.errors.notes}</FieldError>
            </Field>
            <Field data-invalid={!!form.errors.login_email}>
                <FieldLabel htmlFor="unit-owner-email">
                    Portal login email
                </FieldLabel>
                <Input
                    id="unit-owner-email"
                    type="email"
                    maxLength={255}
                    value={form.data.login_email}
                    aria-invalid={!!form.errors.login_email}
                    onChange={(event) =>
                        form.setData('login_email', event.target.value)
                    }
                />
                <FieldError>{form.errors.login_email}</FieldError>
            </Field>
        </FormOverlay>
    );
}
