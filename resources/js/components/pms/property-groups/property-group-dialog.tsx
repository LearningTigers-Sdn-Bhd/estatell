import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { store } from '@/routes/admin/property-groups';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

function PropertyGroupForm({ open, onOpenChange }: Props) {
    const form = useForm({ name: '' });
    const { data, errors } = form;

    const submit = () =>
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title="New property group"
            description="Properties run by one business. Their staff can be given access to each other's properties."
            errors={errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel="Create group"
            processing={form.processing}
        >
            <Field data-invalid={!!errors.name}>
                <FieldLabel htmlFor="property-group-name">Name</FieldLabel>
                <Input
                    id="property-group-name"
                    name="name"
                    placeholder="e.g. Borneo Lodges"
                    maxLength={100}
                    value={data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!errors.name}
                    autoFocus
                />
                <FieldError>{errors.name}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/** Creates a group of Admin › Property groups. */
export function PropertyGroupDialog(props: Props) {
    return <PropertyGroupForm key={useFreshOnOpen(props.open)} {...props} />;
}
