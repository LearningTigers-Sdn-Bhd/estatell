import { useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { store, update } from '@/routes/settings/unit-owners';

type UnitOwner = App.Data.UnitOwners.UnitOwnerRowData;
type Kind = App.Enums.UnitOwnerKind;

function TextField({
    id,
    label,
    value,
    error,
    onChange,
    type = 'text',
    maxLength = 120,
    placeholder,
    description,
    required = true,
    multiline = false,
}: {
    id: string;
    label: string;
    value: string;
    error?: string;
    onChange: (value: string) => void;
    type?: string;
    maxLength?: number;
    placeholder?: string;
    description?: ReactNode;
    required?: boolean;
    multiline?: boolean;
}) {
    const props = {
        id,
        value,
        maxLength,
        placeholder,
        required,
        'aria-invalid': !!error,
    };

    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            {multiline ? (
                <Textarea
                    {...props}
                    rows={2}
                    onChange={(event) => onChange(event.target.value)}
                />
            ) : (
                <Input
                    {...props}
                    type={type}
                    onChange={(event) => onChange(event.target.value)}
                />
            )}
            {description && <FieldDescription>{description}</FieldDescription>}
            <FieldError>{error}</FieldError>
        </Field>
    );
}

export function UnitOwnerForm({
    unitOwner,
    kinds,
    genders,
    onClose,
}: {
    unitOwner: UnitOwner | null;
    kinds: EnumOption[];
    genders: EnumOption[];
    onClose: () => void;
}) {
    const form = useForm({
        kind: (unitOwner?.kind ?? 'individual') as Kind,
        name: unitOwner?.name ?? '',
        identity_number: unitOwner?.identityNumber ?? '',
        gender: unitOwner?.gender ?? '',
        phone: unitOwner?.phone ?? '',
        email: unitOwner?.email ?? '',
        address: unitOwner?.address ?? '',
        registration_number: unitOwner?.registrationNumber ?? '',
        pic_name: unitOwner?.picName ?? '',
        pic_identity_number: unitOwner?.picIdentityNumber ?? '',
        pic_gender: unitOwner?.picGender ?? '',
        pic_phone: unitOwner?.picPhone ?? '',
        pic_email: unitOwner?.picEmail ?? '',
        notes: unitOwner?.notes ?? '',
        login_email: unitOwner?.loginEmail ?? '',
    });
    const { data, errors, setData } = form;
    const company = data.kind === 'company';
    const text = (field: keyof typeof data, label: string, extra = {}) => (
        <TextField
            id={`unit-owner-${field}`}
            label={label}
            value={String(data[field] ?? '')}
            error={errors[field]}
            onChange={(value) => setData(field, value as never)}
            {...extra}
        />
    );
    const gender = (field: 'gender' | 'pic_gender') => (
        <Field data-invalid={!!errors[field]}>
            <FieldLabel htmlFor={`unit-owner-${field}`}>Gender</FieldLabel>
            <EnumSelect
                id={`unit-owner-${field}`}
                options={genders}
                value={data[field]}
                placeholder="Select gender"
                aria-invalid={!!errors[field]}
                onValueChange={(value) => setData(field, value)}
            />
            <FieldError>{errors[field]}</FieldError>
        </Field>
    );
    const loginSuggestion = company ? data.pic_email : data.email;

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
            <Field>
                <FieldLabel>Owner type</FieldLabel>
                <ToggleGroup
                    variant="outline"
                    spacing={0}
                    value={[data.kind]}
                    onValueChange={(value) => {
                        if (value[0]) setData('kind', value[0] as Kind);
                    }}
                    aria-label="Owner type"
                >
                    {kinds.map((kind) => (
                        <ToggleGroupItem
                            key={kind.value}
                            value={kind.value}
                            className="px-4 aria-pressed:bg-primary aria-pressed:text-primary-foreground data-pressed:bg-primary data-pressed:text-primary-foreground"
                        >
                            {kind.label}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <FieldDescription>
                    {company
                        ? 'A company owns the units. Add the person in charge below.'
                        : 'A person owns the units.'}
                </FieldDescription>
                <FieldError>{errors.kind}</FieldError>
            </Field>

            {company ? (
                <>
                    {text('name', 'Company name')}
                    {text('registration_number', 'Business registration no.', {
                        maxLength: 40,
                    })}
                    {text('address', 'Company address', {
                        multiline: true,
                        maxLength: 500,
                    })}
                    {text('email', 'Company email', {
                        type: 'email',
                        maxLength: 255,
                    })}
                    <FieldSet>
                        <FieldLegend variant="label">
                            Person in charge
                        </FieldLegend>
                        {text('pic_name', 'Name')}
                        {text('pic_identity_number', 'IC number', {
                            maxLength: 30,
                        })}
                        {gender('pic_gender')}
                        {text('pic_phone', 'Phone (WhatsApp)', {
                            type: 'tel',
                            maxLength: 40,
                            placeholder: '+60 12 345 6789',
                        })}
                        {text('pic_email', 'Email', {
                            type: 'email',
                            maxLength: 255,
                        })}
                    </FieldSet>
                </>
            ) : (
                <>
                    {text('name', 'Name')}
                    {text('identity_number', 'IC number', { maxLength: 30 })}
                    {gender('gender')}
                    {text('phone', 'Phone (WhatsApp)', {
                        type: 'tel',
                        maxLength: 40,
                        placeholder: '+60 12 345 6789',
                    })}
                    {text('email', 'Email', {
                        type: 'email',
                        maxLength: 255,
                    })}
                    {text('address', 'Address', {
                        multiline: true,
                        maxLength: 500,
                    })}
                </>
            )}

            <FieldSet>
                <FieldLegend variant="label">Portal access</FieldLegend>
                {text('login_email', 'Portal login email', {
                    type: 'email',
                    maxLength: 255,
                    required: false,
                    description: (
                        <>
                            Optional. The owner signs in here to see their own
                            units.
                            {loginSuggestion &&
                                data.login_email !== loginSuggestion && (
                                    <Button
                                        type="button"
                                        variant="link"
                                        size="xs"
                                        onClick={() =>
                                            setData(
                                                'login_email',
                                                loginSuggestion,
                                            )
                                        }
                                    >
                                        Use {loginSuggestion}
                                    </Button>
                                )}
                        </>
                    ),
                })}
                {text('notes', 'Notes', {
                    multiline: true,
                    maxLength: 500,
                    required: false,
                })}
            </FieldSet>
        </FormOverlay>
    );
}
