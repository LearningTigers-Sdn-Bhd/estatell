import { ChevronRight, Plus, TriangleAlert, X } from 'lucide-react';
import { useState } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import {
    GuestIdentityFields,
    emptyGuestIdentity,
} from '@/components/pms/guest-identity-fields';
import { DuplicateWarning } from '@/components/pms/guests/duplicate-warning';
import { GuestAutocompleteField } from '@/components/pms/guests/guest-autocomplete-field';
import { GuestDetailsFields } from '@/components/pms/guests/guest-details-fields';
import type { GuestDetails } from '@/components/pms/guests/guest-details-fields';
import { guestRenamed } from '@/components/pms/guests/guest-edit-note';
import { GuestSaveNote } from '@/components/pms/guests/guest-save-note';
import { MyKadScanner } from '@/components/pms/mykad-scanner';
import { GuestMykadToggle } from '@/components/pms/reservations/guest-mykad-toggle';
import { isEmptyGuest } from '@/components/pms/reservations/guest-mykad';
import {
    useGuestMykadRow,
    useMykadTarget,
} from '@/components/pms/reservations/use-guest-mykad';
import type { MykadTargetControls } from '@/components/pms/reservations/use-guest-mykad';
import {
    emptyGuest,
    guestEdited,
    guestLabel,
    linkGuest,
    pickedCriteria,
    pickedFrom,
    firstUnitWithSpace,
    fullNote,
    fullUnits,
    totalCapacity,
    unlinkGuest,
    unitsWithoutGuest,
} from '@/components/pms/reservations/booking-guests';
import type { BookingGuest } from '@/components/pms/reservations/booking-guests';
import type { UnitOption } from '@/components/pms/reservations/booking-lines';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import type { GuestMatchCriteria } from '@/hooks/use-guest-matches';
import { useMykadReaderOn } from '@/hooks/use-mykad-reader';

type Errors = Record<string, string | undefined>;

const NOT_STAYING = '';

/** The columns of a guest row from `lg`: chevron and MyKad toggle, name, phone, stays in and remove. */
const GUEST_COLUMNS =
    'lg:grid-cols-[4.25rem_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_2rem]';

/** The columns of the one guest row of `single` mode: chevron and MyKad toggle, name and phone. */
const SINGLE_GUEST_COLUMNS =
    'lg:grid-cols-[4.25rem_minmax(0,1.4fr)_minmax(0,1fr)]';

/** The same two with no MyKad toggles: the first column holds only the chevron. */
const GUEST_COLUMNS_NO_MYKAD =
    'lg:grid-cols-[2rem_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_2rem]';

const SINGLE_GUEST_COLUMNS_NO_MYKAD =
    'lg:grid-cols-[2rem_minmax(0,1.4fr)_minmax(0,1fr)]';

function guestColumns(single: boolean, withMykad: boolean): string {
    if (withMykad) {
        return single ? SINGLE_GUEST_COLUMNS : GUEST_COLUMNS;
    }

    return single ? SINGLE_GUEST_COLUMNS_NO_MYKAD : GUEST_COLUMNS_NO_MYKAD;
}

/** The fields of a guest row that sit in the main row. An error elsewhere opens the row. */
const MAIN_ROW_FIELDS = ['full_name', 'phone', 'stays_in'];

function GuestsHeader({
    single,
    withMykad,
}: {
    single: boolean;
    withMykad: boolean;
}) {
    return (
        <div
            className={`hidden gap-3 rounded-t-lg border-b bg-muted px-3 py-2 text-xs font-medium text-muted-foreground lg:grid ${guestColumns(single, withMykad)}`}
        >
            <span />
            <span>Guest</span>
            <span>Phone</span>
            {!single && (
                <>
                    <span>Stays in</span>
                    <span />
                </>
            )}
        </div>
    );
}

function GuestRow({
    index,
    guest,
    guests,
    units,
    canManageGuests,
    canAddIdentity,
    identityDocumentTypes,
    mykadTarget,
    withMykad,
    countries,
    genders,
    locales,
    errors,
    single,
    onChange,
    onRemove,
}: {
    index: number;
    guest: BookingGuest;
    guests: BookingGuest[];
    units: UnitOption[];
    canManageGuests: boolean;
    canAddIdentity: boolean;
    identityDocumentTypes: EnumOption[];
    mykadTarget: MykadTargetControls;
    /** Whether the rows have a MyKad toggle, so the first column fits one. */
    withMykad: boolean;
    countries: EnumOption[];
    genders: EnumOption[];
    locales: EnumOption[];
    errors: Errors;
    single: boolean;
    onChange: (patch: Partial<BookingGuest> | BookingGuest) => void;
    onRemove: () => void;
}) {
    const prefix = single ? 'guest.' : `guests.${index}.`;
    const error = (field: string) => errors[`${prefix}${field}`];
    const [checked, setChecked] = useState<GuestMatchCriteria>({});
    const [dismissed, setDismissed] = useState('');
    const [open, setOpen] = useState(true);
    const full = fullUnits(guests, units, index);
    const criteria = JSON.stringify(checked);
    const hiddenError = Object.keys(errors).some(
        (key) =>
            key.startsWith(prefix) &&
            !MAIN_ROW_FIELDS.includes(key.slice(prefix.length)),
    );
    // The rename warning is in the expanded part, so a renamed guest keeps the row open.
    const renamed =
        guest.guest !== null &&
        guestRenamed(guest.guest.fullName, guest.full_name);
    const expanded = open || hiddenError || renamed;
    const label = guestLabel(guest, index);
    const mykad = useGuestMykadRow({
        rowKey: guest.key,
        values: guest,
        target: mykadTarget,
        apply: onChange,
        onFilled: () => setOpen(true),
    });

    const checkForDuplicates = () => {
        if (guest.guest === null) {
            setChecked({
                name: guest.full_name,
                email: guest.email,
                phone: guest.phone,
                date_of_birth: guest.date_of_birth,
            });
        }
    };

    return (
        <GuestAutocompleteField
            idPrefix={`guest-${index}`}
            values={guest}
            linked={guest.guest}
            existingOnly={!canManageGuests}
            labelClassName={{ full_name: 'lg:sr-only', phone: 'lg:sr-only' }}
            nameBadges={
                <>
                    {index === 0 && !single && (
                        <Badge variant="secondary">Booker</Badge>
                    )}
                    {guest.guest !== null && (
                        <Badge variant="outline">Existing</Badge>
                    )}
                    {guest.guest === null && guest.full_name.trim() !== '' && (
                        <Badge variant="outline">New</Badge>
                    )}
                    {guest.guest?.isVip && <Badge>VIP</Badge>}
                    {(guest.guest?.isBlacklisted ||
                        (guest.guest?.blacklistedAt.length ?? 0) > 0) && (
                        <TriangleAlert
                            className="text-destructive"
                            role="img"
                            aria-label="Blacklisted"
                        />
                    )}
                </>
            }
            errors={{
                full_name: error('full_name'),
                phone: error('phone'),
                email: error('email'),
                guest_id: error('guest_id'),
            }}
            onChange={(field, value) => onChange({ [field]: value })}
            onPick={(picked) => {
                mykad.forget();
                onChange(linkGuest(guest, picked));
            }}
            onUnlink={() => onChange(unlinkGuest(guest))}
            onLeave={checkForDuplicates}
        >
            {(parts) => (
                <Collapsible
                    open={expanded}
                    onOpenChange={setOpen}
                    className="flex flex-col"
                >
                    <div
                        className={`grid gap-3 p-3 ${guestColumns(single, withMykad)}`}
                    >
                        <div className="flex items-start gap-1">
                            <CollapsibleTrigger
                                render={
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label={`${expanded ? 'Hide' : 'Show'} the details of ${label}`}
                                        className="group/row"
                                    />
                                }
                            >
                                <ChevronRight className="transition-transform group-data-[panel-open]/row:rotate-90" />
                            </CollapsibleTrigger>
                            {canManageGuests && (
                                <GuestMykadToggle
                                    label={label}
                                    state={mykad.state}
                                    onPress={mykad.press}
                                />
                            )}
                        </div>
                        {parts.name}
                        {parts.phone}
                        {!single && (
                            <>
                                <Field data-invalid={!!error('stays_in')}>
                                    <FieldLabel
                                        htmlFor={`guest-${index}-stays_in`}
                                        className="lg:sr-only"
                                    >
                                        Stays in
                                    </FieldLabel>
                                    <SearchableSelect
                                        id={`guest-${index}-stays_in`}
                                        placeholder={
                                            units.length === 0
                                                ? 'Add a room or bed first'
                                                : 'Select a unit'
                                        }
                                        options={[
                                            ...(index === 0
                                                ? [
                                                      {
                                                          value: NOT_STAYING,
                                                          label: 'Not staying',
                                                      },
                                                  ]
                                                : []),
                                            ...units.map((unit) => ({
                                                value: unit.value,
                                                label: unit.label,
                                                disabled:
                                                    full.has(unit.value) &&
                                                    unit.value !==
                                                        guest.stays_in,
                                            })),
                                        ]}
                                        value={guest.stays_in}
                                        onValueChange={(value) =>
                                            onChange({ stays_in: value })
                                        }
                                        invalid={!!error('stays_in')}
                                        clearable={false}
                                    />
                                    <FieldError>{error('stays_in')}</FieldError>
                                </Field>
                                <div className="flex items-start justify-end">
                                    {index > 0 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            aria-label={`Remove ${label}`}
                                            onClick={onRemove}
                                        >
                                            <X />
                                        </Button>
                                    )}
                                </div>
                            </>
                        )}
                    </div>

                    <CollapsibleContent>
                        <div className="flex flex-col gap-4 px-3 pb-3 lg:px-14">
                            {parts.linked}
                            {parts.notes}

                            {canManageGuests &&
                                guest.guest !== null &&
                                pickedFrom(guest.guest) !== null && (
                                    <DuplicateWarning
                                        picked
                                        criteria={pickedCriteria(guest.guest)}
                                        onUse={(match) => {
                                            mykad.forget();
                                            onChange(linkGuest(guest, match));
                                        }}
                                    />
                                )}
                            {canManageGuests &&
                                guest.guest !== null &&
                                (guestEdited(guest) ||
                                    pickedFrom(guest.guest) !== null) && (
                                    <GuestSaveNote
                                        guest={guest.guest}
                                        typedName={guest.full_name}
                                        adding={
                                            pickedFrom(guest.guest) !== null
                                        }
                                        edited={guestEdited(guest)}
                                    />
                                )}
                            <FieldError>{error('update_profile')}</FieldError>

                            {!canManageGuests && (
                                <div className="max-w-sm">{parts.email}</div>
                            )}
                            {canManageGuests && (
                                <GuestDetailsFields
                                    columns={3}
                                    order="contact-first"
                                    leading={parts.email}
                                    trailing={
                                        guest.guest === null &&
                                        canAddIdentity && (
                                            <GuestIdentityFields
                                                guestId={null}
                                                values={
                                                    guest.identity ??
                                                    emptyGuestIdentity(
                                                        guest.nationality_code,
                                                    )
                                                }
                                                types={identityDocumentTypes}
                                                errors={{
                                                    identity_type:
                                                        error('identity_type'),
                                                    identity_number:
                                                        error(
                                                            'identity_number',
                                                        ),
                                                    identity_country_code:
                                                        error(
                                                            'identity_country_code',
                                                        ),
                                                }}
                                                onChange={(patch) =>
                                                    onChange({
                                                        identity: {
                                                            ...(guest.identity ??
                                                                emptyGuestIdentity(
                                                                    guest.nationality_code,
                                                                )),
                                                            ...patch,
                                                        },
                                                    })
                                                }
                                            />
                                        )
                                    }
                                    idPrefix={`guest-${index}-`}
                                    errorPrefix={prefix}
                                    values={guest}
                                    errors={errors}
                                    onChange={(
                                        field: keyof GuestDetails,
                                        value: string,
                                    ) => onChange({ [field]: value })}
                                    countries={countries}
                                    genders={genders}
                                    locales={locales}
                                />
                            )}

                            {guest.guest === null &&
                                canManageGuests &&
                                criteria !== dismissed && (
                                    <DuplicateWarning
                                        criteria={checked}
                                        onUse={(match) => {
                                            mykad.forget();
                                            onChange(linkGuest(guest, match));
                                        }}
                                        onDismiss={() => setDismissed(criteria)}
                                    />
                                )}
                        </div>
                    </CollapsibleContent>
                </Collapsible>
            )}
        </GuestAutocompleteField>
    );
}

/**
 * The Guests section: a table with one collapsible row for each guest. The booker is the first row. Name, Phone and
 * the unit the guest stays in are in the row; Email, the guest card, what saving does to a changed guest, the duplicate warning and the
 * guest details are in the expanded part. The footer counts the units without a guest and adds a guest. Units
 * without a guest are allowed. Once every unit is full, **Add guest** is off and the footer says how many guests the
 * booking holds. `single` shows one guest with no unit, no footer and errors under `guest.`, for the
 * payer of the New event page.
 */
export function BookingGuestsSection({
    guests,
    units,
    canManageGuests,
    canAddIdentity = false,
    identityDocumentTypes = [],
    countries,
    defaultNationalityCode,
    genders,
    locales,
    errors,
    single = false,
    onChange,
}: {
    guests: BookingGuest[];
    units: UnitOption[];
    canManageGuests: boolean;
    /** Whether a new guest's ID may be typed (`guests.manage` and `guests.view-documents`). */
    canAddIdentity?: boolean;
    identityDocumentTypes?: EnumOption[];
    countries: EnumOption[];
    defaultNationalityCode: string;
    genders: EnumOption[];
    locales: EnumOption[];
    errors: Errors;
    /** One guest row with no unit column, remove button or footer. Errors arrive as `guest.{field}`. */
    single?: boolean;
    onChange: (guests: BookingGuest[]) => void;
}) {
    const empty = unitsWithoutGuest(guests, units.length);
    const nextUnit = firstUnitWithSpace(guests, units);
    const allFull = units.length > 0 && nextUnit === '';
    const mykadTarget = useMykadTarget(
        canManageGuests
            ? guests.map((guest) => ({
                  key: guest.key,
                  empty: isEmptyGuest(guest),
              }))
            : [],
    );
    /** The rows have a MyKad toggle when the chip above them shows. */
    const withMykad = useMykadReaderOn() && canManageGuests;

    return (
        <div className="flex flex-col gap-2">
            {canManageGuests && <MyKadScanner className="justify-end" />}
            <div className="rounded-lg border">
                <GuestsHeader single={single} withMykad={withMykad} />
                <div className="divide-y">
                    {guests.map((guest, index) => (
                        <GuestRow
                            key={guest.key}
                            index={index}
                            guest={guest}
                            guests={guests}
                            units={units}
                            canManageGuests={canManageGuests}
                            canAddIdentity={canAddIdentity}
                            identityDocumentTypes={identityDocumentTypes}
                            mykadTarget={mykadTarget}
                            withMykad={withMykad}
                            countries={countries}
                            genders={genders}
                            locales={locales}
                            errors={errors}
                            single={single}
                            onChange={(patch) =>
                                onChange(
                                    guests.map((one) =>
                                        one.key === guest.key
                                            ? { ...one, ...patch }
                                            : one,
                                    ),
                                )
                            }
                            onRemove={() =>
                                onChange(
                                    guests.filter(
                                        (one) => one.key !== guest.key,
                                    ),
                                )
                            }
                        />
                    ))}
                </div>
                {!single && (
                    <div className="flex items-center justify-between gap-3 rounded-b-lg border-t bg-muted/50 px-3 py-2">
                        <FieldDescription>
                            {units.length === 0
                                ? 'Add a room or bed line first.'
                                : allFull
                                  ? fullNote(totalCapacity(units))
                                  : empty === 0
                                    ? 'Every unit has a guest.'
                                    : `${empty} ${empty === 1 ? 'unit' : 'units'} without a guest`}
                        </FieldDescription>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={guests.length >= 20 || allFull}
                            onClick={() =>
                                onChange([
                                    ...guests,
                                    emptyGuest(
                                        nextUnit,
                                        defaultNationalityCode,
                                    ),
                                ])
                            }
                        >
                            <Plus data-icon="inline-start" />
                            Add guest
                        </Button>
                    </div>
                )}
            </div>
        </div>
    );
}
