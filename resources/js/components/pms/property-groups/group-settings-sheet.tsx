import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { update } from '@/routes/admin/property-groups';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    group: App.Data.Platform.PropertyGroupData;
};

function GroupSettingsForm({ open, onOpenChange, group }: Props) {
    const form = useForm({
        name: group.name,
        share_guest_profiles: group.shareGuestProfiles,
    });
    const { data, errors } = form;

    return (
        <FormOverlay
            variant="sheet"
            open={open}
            onOpenChange={onOpenChange}
            title="Group settings"
            description={group.name}
            errors={errors}
            dirty={form.isDirty}
            onSubmit={() =>
                form.put(update.url({ propertyGroup: group.id }), {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                })
            }
            submitLabel="Save settings"
            processing={form.processing}
        >
            <Field data-invalid={!!errors.name}>
                <FieldLabel htmlFor="group-settings-name">Name</FieldLabel>
                <Input
                    id="group-settings-name"
                    name="name"
                    maxLength={100}
                    value={data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!errors.name}
                />
                <FieldError>{errors.name}</FieldError>
            </Field>
            <Field orientation="horizontal">
                <FieldContent>
                    <FieldLabel htmlFor="group-settings-guest-sharing">
                        Share guest profiles
                    </FieldLabel>
                    <FieldDescription id="group-settings-guest-sharing-description">
                        Guests of these properties can be linked, so a
                        correction at one updates the others. Only for
                        properties of one company.
                    </FieldDescription>
                </FieldContent>
                <Switch
                    id="group-settings-guest-sharing"
                    checked={data.share_guest_profiles}
                    aria-describedby="group-settings-guest-sharing-description"
                    onCheckedChange={(checked) =>
                        form.setData('share_guest_profiles', checked)
                    }
                />
            </Field>
        </FormOverlay>
    );
}

/** The name and guest sharing of one group of Admin › Property groups. */
export function GroupSettingsSheet(props: Props) {
    return (
        <GroupSettingsForm
            key={`${useFreshOnOpen(props.open)}-${props.group.id}`}
            {...props}
        />
    );
}
