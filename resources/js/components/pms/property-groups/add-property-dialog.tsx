import { useForm } from '@inertiajs/react';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { store } from '@/routes/admin/property-groups/properties';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    group: App.Data.Platform.PropertyGroupData;
    /** The properties that are in no group. */
    ungrouped: EnumOption[];
};

function AddPropertyForm({ open, onOpenChange, group, ungrouped }: Props) {
    const form = useForm({ property: '' });
    const { data, errors } = form;

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title={`Add a property to ${group.name}`}
            description="Staff of the group can then be given access to it. Nobody gets access by this alone."
            errors={errors}
            onSubmit={() =>
                form.post(store.url({ propertyGroup: group.id }), {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                })
            }
            submitLabel="Add property"
            submitDisabled={data.property === ''}
            processing={form.processing}
        >
            <Field data-invalid={!!errors.property}>
                <FieldLabel htmlFor="add-group-property">Property</FieldLabel>
                <SearchableSelect
                    id="add-group-property"
                    options={ungrouped}
                    value={data.property}
                    onValueChange={(property) =>
                        form.setData('property', property)
                    }
                    placeholder="Choose a property"
                    emptyText="No property without a group matches."
                    invalid={!!errors.property}
                />
                {group.shareGuestProfiles && (
                    <FieldDescription>
                        This group shares guest profiles. Add only a property of
                        the same company.
                    </FieldDescription>
                )}
                <FieldError>{errors.property}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/** Puts a property that is in no group in one group of Admin › Property groups. */
export function AddPropertyDialog(props: Props) {
    return (
        <AddPropertyForm
            key={`${useFreshOnOpen(props.open)}-${props.group.id}`}
            {...props}
        />
    );
}
