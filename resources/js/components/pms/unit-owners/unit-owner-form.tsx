import { useForm } from '@inertiajs/react';
import { Building2, UserRound } from 'lucide-react';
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
        'aria-describedby': description ? `${id}-hint` : undefined,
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
            {description && (
                <FieldDescription id={`${id}-hint`}>
                    {description}
                </FieldDescription>
            )}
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
                name={field}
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
            size="lg"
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
                    className="w-full"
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
                            className="h-10 flex-1 px-4 aria-pressed:bg-primary aria-pressed:text-primary-foreground data-pressed:bg-primary data-pressed:text-primary-foreground"
                        >
                            {kind.value === 'company' ? (
                                <Building2 />
                            ) : (
                                <UserRound />
                            )}
                            {kind.label}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <FieldError>{errors.kind}</FieldError>
            </Field>

            <FieldSet className="border-t pt-5">
                <FieldLegend>
                    {company ? 'Company details' : 'Owner details'}
                </FieldLegend>
                {text('name', company ? 'Company name' : 'Full name')}
                {company ? (
                    text('registration_number', 'Business registration no.', {
                        maxLength: 40,
                    })
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2">
                        {text('identity_number', 'IC number', {
                            maxLength: 30,
                        })}
                        {gender('gender')}
                    </div>
                )}
            </FieldSet>

            <FieldSet className="border-t pt-5">
                <FieldLegend>Contact details</FieldLegend>
                <div
                    className={
                        company ? undefined : 'grid gap-4 sm:grid-cols-2'
                    }
                >
                    {!company &&
                        text('phone', 'Phone (WhatsApp)', {
                            type: 'tel',
                            maxLength: 40,
                            placeholder: '+60 12 345 6789',
                        })}
                    {text('email', company ? 'Company email' : 'Email', {
                        type: 'email',
                        maxLength: 255,
                    })}
                </div>
                {text('address', company ? 'Company address' : 'Address', {
                    multiline: true,
                    maxLength: 500,
                })}
            </FieldSet>

            {company && (
                <FieldSet className="border-t pt-5">
                    <FieldLegend>Person in charge</FieldLegend>
                    {text('pic_name', 'Full name')}
                    <div className="grid gap-4 sm:grid-cols-2">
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
                    </div>
                </FieldSet>
            )}

            <FieldSet className="rounded-xl border bg-muted/30 p-4">
                <FieldLegend>Portal access</FieldLegend>
                {text('login_email', 'Portal login email', {
                    type: 'email',
                    maxLength: 255,
                    required: false,
                    description: (
                        <>
                            {unitOwner?.loginEmail
                                ? 'Clearing this email removes the owner’s portal access to this property when you save.'
                                : 'Optional. Add an email to give this owner portal access.'}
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
            </FieldSet>
            {text('notes', 'Notes (optional)', {
                multiline: true,
                maxLength: 500,
                required: false,
            })}
        </FormOverlay>
    );
}
