import { useForm } from '@inertiajs/react';
import type { EnumOption } from '@/components/pms/enum-select';
import { EnumSelect } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { store } from '@/routes/admin/ai-templates';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Templates with published rules, Default first. */
    copyOptions: EnumOption[];
    /** The template to copy, picked from a row's Duplicate. Default when left out. */
    copyFromId?: string;
};

function NewAiTemplateForm({
    open,
    onOpenChange,
    copyOptions,
    copyFromId,
}: Props) {
    const form = useForm({
        name: '',
        copy_from_id: copyFromId ?? copyOptions[0]?.value ?? '',
    });
    const { data, errors } = form;

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title="Add AI template"
            description="Starts as a copy of another template's published rules, safety rules included. It stays a draft until you publish it."
            errors={errors}
            dirty={form.isDirty}
            onSubmit={() =>
                form.post(store.url(), {
                    preserveScroll: true,
                    onSuccess: () => onOpenChange(false),
                })
            }
            submitLabel="Add template"
            processing={form.processing}
        >
            <Field data-invalid={!!errors.name}>
                <FieldLabel htmlFor="ai-template-name">Name</FieldLabel>
                <Input
                    id="ai-template-name"
                    name="name"
                    placeholder="e.g. Resort"
                    maxLength={100}
                    value={data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!errors.name}
                    autoFocus
                />
                <FieldDescription>
                    Admins see this name when they pick a template for a
                    property. Guests never see it.
                </FieldDescription>
                <FieldError>{errors.name}</FieldError>
            </Field>
            <Field data-invalid={!!errors.copy_from_id}>
                <FieldLabel htmlFor="ai-template-copy-from">
                    Copy rules from
                </FieldLabel>
                <EnumSelect
                    id="ai-template-copy-from"
                    name="copy_from_id"
                    options={copyOptions}
                    value={data.copy_from_id}
                    placeholder="Choose a template"
                    onValueChange={(value) =>
                        form.setData('copy_from_id', value)
                    }
                    aria-invalid={!!errors.copy_from_id}
                />
                <FieldDescription>
                    Takes its live rules. Its unpublished changes are not
                    copied.
                </FieldDescription>
                <FieldError>{errors.copy_from_id}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/** Adds a draft AI template as a copy of another one, from Admin › Content › AI templates. */
export function NewAiTemplateDialog(props: Props) {
    return (
        <NewAiTemplateForm
            key={`${String(useFreshOnOpen(props.open))}-${props.copyFromId ?? ''}`}
            {...props}
        />
    );
}
