import {
    GuestIdentityFields,
    emptyGuestIdentity,
} from '@/components/pms/guest-identity-fields';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { DuplicateWarning } from '@/components/pms/guests/duplicate-warning';
import {
    GuestAddressFields,
    GuestPersonalFields,
} from '@/components/pms/guests/guest-details-fields';
import { guestPageText } from '@/components/pms/guests/guest-edit-note';
import { MyKadScanner } from '@/components/pms/mykad-scanner';
import { TagInput } from '@/components/pms/guests/tag-input';
import { PhoneInput } from '@/components/pms/phone-input';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import type { GuestMatchCriteria } from '@/hooks/use-guest-matches';
import { base64ToFile } from '@/hooks/use-mykad-reader';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { useUpdatedProperties } from '@/hooks/use-updated-properties';
import { update } from '@/routes/guests';

type Guest = App.Data.Guests.GuestData;
type Tag = App.Data.Guests.TagData;

type TextField = 'full_name' | 'email';

type Props = {
    guest: Guest;
    countries: EnumOption[];
    genders: EnumOption[];
    locales: EnumOption[];
    tags: Tag[];
    canViewDocuments: boolean;
    documents: App.Data.Guests.GuestIdentityDocumentData[];
    identityTypes: EnumOption[];
    /** The other properties where an edit is copied to. */
    alsoUpdates: string[];
};

/**
 * The guest's details as an always-open form on the Details tab. New guests start in the add-guest sheet.
 * Tags are sent as names; new names create tags on save. Leaving with unsaved changes asks first.
 * The caller keys it by `guestFormKey`, so it starts over from the saved values after every save.
 */
export function guestFormKey(guest: Guest): string {
    return JSON.stringify([
        guest.fullName,
        guest.email,
        guest.phone,
        guest.nationalityCode,
        guest.dateOfBirth,
        guest.gender,
        guest.preferredLocale,
        guest.addressLine1,
        guest.addressLine2,
        guest.city,
        guest.state,
        guest.postalCode,
        guest.countryCode,
        guest.tin,
        guest.tags.map((tag) => tag.name),
    ]);
}

export function GuestForm({
    guest,
    countries,
    genders,
    locales,
    tags,
    canViewDocuments,
    documents,
    identityTypes,
    alsoUpdates,
}: Props) {
    const updatedProperties = useUpdatedProperties(alsoUpdates);
    const [identitySavedVersion, setIdentitySavedVersion] = useState(0);
    const [scannedPhoto, setScannedPhoto] = useState<string | null>(null);
    const form = useForm({
        full_name: guest.fullName ?? '',
        email: guest.email ?? '',
        phone: guest.phone ?? '',
        nationality_code: guest.nationalityCode ?? '',
        date_of_birth: guest.dateOfBirth ?? '',
        gender: guest.gender ?? '',
        preferred_locale: guest.preferredLocale ?? '',
        address_line1: guest.addressLine1 ?? '',
        address_line2: guest.addressLine2 ?? '',
        city: guest.city ?? '',
        state: guest.state ?? '',
        postal_code: guest.postalCode ?? '',
        country_code: guest.countryCode ?? '',
        tin: guest.tin ?? '',
        tags: (guest.tags ?? []).map((tag) => tag.name),
        ...emptyGuestIdentity(guest.nationalityCode, documents[0]),
        identity_photo: null as File | null,
    });
    const guard = useUnsavedChanges(form.isDirty);
    const { data, errors } = form;
    const [checked, setChecked] = useState<GuestMatchCriteria>({});

    // Possible duplicates are looked up when a field is left, not on every key press.
    const checkForDuplicates = () =>
        setChecked({
            name: data.full_name,
            email: data.email,
            phone: data.phone,
            date_of_birth: data.date_of_birth,
            exclude_guest_id: guest.id,
        });

    const save = (onSaved?: () => void) => {
        const options = {
            onSuccess: () => {
                setIdentitySavedVersion((current) => current + 1);
                form.setDefaults({
                    ...form.data,
                    identity_number: '',
                    identity_document_id: '',
                    identity_photo: null,
                });
                form.reset(
                    'identity_number',
                    'identity_document_id',
                    'identity_photo',
                );
                onSaved?.();
            },
        };

        form.transform((fields) => ({ ...fields, _method: 'put' }));
        form.post(update.url({ guest: guest.id }), options);
    };

    const text = (
        name: TextField,
        label: string,
        props: {
            maxLength: number;
            placeholder: string;
            type?: string;
            autoComplete?: string;
        },
    ) => (
        <Field data-invalid={!!errors[name]}>
            <FieldLabel htmlFor={name}>{label}</FieldLabel>
            <Input
                id={name}
                value={data[name]}
                onChange={(event) => form.setData(name, event.target.value)}
                onBlur={checkForDuplicates}
                aria-invalid={!!errors[name]}
                {...props}
            />
            <FieldError>{errors[name]}</FieldError>
        </Field>
    );

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                save();
            }}
            className="flex flex-col gap-8"
        >
            <div className="grid gap-8 lg:grid-cols-2">
                <div className="flex flex-col gap-8">
                    <FieldError>{errors.identity_number}</FieldError>
                    <FieldError>{errors.identity_photo}</FieldError>
                    {(scannedPhoto || guest.photoUrl) && (
                        <div className="flex items-start gap-4 rounded-lg border border-border bg-card p-3 shadow-xs">
                            <img
                                src={scannedPhoto || guest.photoUrl!}
                                alt={data.full_name || guest.fullName}
                                className="h-28 w-24 shrink-0 rounded-lg border-2 border-border object-cover shadow-sm ring-1 ring-border"
                            />
                            <div className="flex flex-col gap-1 text-xs">
                                <span className="text-sm font-semibold text-foreground">
                                    Cardholder ID Portrait
                                </span>
                                <span className="text-muted-foreground">
                                    {scannedPhoto
                                        ? 'Scanned from MyKad chip — will be saved with guest'
                                        : 'Verified ID photo saved on guest profile'}
                                </span>
                                {data.identity_number && (
                                    <span className="mt-1 font-mono font-medium text-foreground">
                                        NRIC: {data.identity_number}
                                    </span>
                                )}
                                <span className="text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                                    ✓ Cardholder Verified
                                </span>
                            </div>
                        </div>
                    )}
                    <FieldSet>
                        <FieldLegend>Contact</FieldLegend>
                        <FieldGroup>
                            {text('full_name', 'Full name', {
                                maxLength: 150,
                                placeholder: 'Aisyah binti Rahman',
                                autoComplete: 'off',
                            })}
                            <div className="grid gap-4 sm:grid-cols-2">
                                {text('email', 'Email', {
                                    maxLength: 255,
                                    placeholder: 'guest@example.com',
                                    type: 'email',
                                    autoComplete: 'off',
                                })}

                                <Field data-invalid={!!errors.phone}>
                                    <FieldLabel htmlFor="phone">
                                        Phone
                                    </FieldLabel>
                                    <PhoneInput
                                        id="phone"
                                        value={data.phone}
                                        onChange={(value) =>
                                            form.setData('phone', value)
                                        }
                                        onBlur={checkForDuplicates}
                                        invalid={!!errors.phone}
                                    />
                                    <FieldDescription>
                                        Without a country code, the number is
                                        read as a local number.
                                    </FieldDescription>
                                    <FieldError>{errors.phone}</FieldError>
                                </Field>
                            </div>
                            {canViewDocuments && (
                                <GuestIdentityFields
                                    guestId={guest.id}
                                    savedVersion={identitySavedVersion}
                                    document={documents[0]}
                                    values={data}
                                    types={identityTypes}
                                    errors={errors}
                                    disabled={form.processing}
                                    onRemoved={() => {
                                        form.clearErrors(
                                            'identity_number',
                                            'identity_type',
                                            'identity_document_id',
                                            'identity_country_code',
                                            'identity_photo',
                                        );
                                        form.setData('identity_photo', null);
                                        setScannedPhoto(null);
                                    }}
                                    onChange={(patch) =>
                                        form.setData({
                                            ...form.data,
                                            ...patch,
                                        })
                                    }
                                />
                            )}
                            <DuplicateWarning criteria={checked} />
                        </FieldGroup>
                    </FieldSet>

                    <FieldSet>
                        <FieldLegend>Personal details</FieldLegend>
                        <GuestPersonalFields
                            values={data}
                            errors={errors}
                            onChange={(field, value) =>
                                form.setData(field, value)
                            }
                            countries={countries}
                            genders={genders}
                            locales={locales}
                            onDateOfBirthChange={(value) =>
                                setChecked({
                                    name: data.full_name,
                                    email: data.email,
                                    phone: data.phone,
                                    date_of_birth: value,
                                    exclude_guest_id: guest.id,
                                })
                            }
                        />
                    </FieldSet>

                    <FieldSet>
                        <FieldLegend>Tags</FieldLegend>
                        <Field data-invalid={!!errors.tags}>
                            <TagInput
                                id="tags"
                                value={data.tags}
                                onChange={(value) =>
                                    form.setData('tags', value)
                                }
                                suggestions={tags.map((tag) => tag.name)}
                                invalid={!!errors.tags}
                            />
                            <FieldError>{errors.tags}</FieldError>
                        </Field>
                    </FieldSet>
                </div>
                <div className="flex flex-col gap-8">
                    <FieldSet>
                        <FieldLegend>Address</FieldLegend>
                        <GuestAddressFields
                            values={data}
                            errors={errors}
                            onChange={(field, value) =>
                                form.setData(field, value)
                            }
                            countries={countries}
                        />
                    </FieldSet>

                    <FieldSet>
                        <FieldLegend>E-invoice</FieldLegend>
                        <Field data-invalid={!!errors.tin}>
                            <FieldLabel htmlFor="tin">
                                Tax number (TIN)
                            </FieldLabel>
                            <Input
                                id="tin"
                                value={data.tin}
                                onChange={(event) =>
                                    form.setData(
                                        'tin',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                                maxLength={20}
                                placeholder="IG12345678900"
                                autoComplete="off"
                                aria-invalid={!!errors.tin}
                            />
                            <FieldDescription>
                                The guest's LHDN tax number, used on their
                                e-invoice. It starts with IG.
                            </FieldDescription>
                            <FieldError>{errors.tin}</FieldError>
                        </Field>
                    </FieldSet>
                </div>
            </div>

            {updatedProperties.length > 0 && (
                <FieldDescription>
                    {guestPageText(guest.fullName, updatedProperties)}
                </FieldDescription>
            )}

            <footer className="flex flex-wrap items-center justify-between gap-2">
                <MyKadScanner
                    onScan={(card) => {
                        setScannedPhoto(
                            canViewDocuments ? card.photo_base64 : null,
                        );
                        form.setData({
                            ...form.data,
                            full_name: card.name,
                            nationality_code: 'MY',
                            date_of_birth: card.date_of_birth,
                            gender: card.gender,
                            address_line1: card.address_line1,
                            address_line2: card.address_line2,
                            city: card.city,
                            state: card.state,
                            postal_code: card.postal_code,
                            country_code: 'MY',
                            identity_number: canViewDocuments
                                ? card.formatted_ic || card.ic_number
                                : '',
                            identity_document_id: String(
                                documents.find(
                                    (document) => document.type === 'mykad',
                                )?.id ?? '',
                            ),
                            identity_type: 'mykad',
                            identity_country_code: 'MY',
                            identity_photo:
                                canViewDocuments && card.photo_base64
                                    ? base64ToFile(
                                          card.photo_base64,
                                          'mykad_portrait.jpg',
                                      )
                                    : null,
                        });
                    }}
                />
                <div className="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={!form.isDirty || form.processing}
                        onClick={() => form.reset()}
                    >
                        Discard changes
                    </Button>
                    <Button
                        type="submit"
                        disabled={!form.isDirty || form.processing}
                        focusableWhenDisabled
                    >
                        {form.processing && (
                            <Spinner data-icon="inline-start" />
                        )}
                        Save changes
                    </Button>
                </div>
            </footer>
            <UnsavedChangesDialog
                guard={guard}
                name={guest.fullName}
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
        </form>
    );
}
