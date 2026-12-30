import { Link, router } from '@inertiajs/react';
import {
    ArrowRightLeft,
    BookUser,
    ChevronRight,
    IdCard,
    MoreHorizontal,
    Receipt,
    Replace,
    TriangleAlert,
    UserMinus,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { EnumSelect } from '@/components/pms/enum-select';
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
import { StatusBadge } from '@/components/pms/status-badge';
import {
    emptyGuest,
    guestEdited,
    guestsPayload,
    linkGuest,
    pickedCriteria,
    pickedFrom,
    profileChanged,
    unlinkGuest,
} from '@/components/pms/reservations/booking-guests';
import type { BookingGuest } from '@/components/pms/reservations/booking-guests';
import { GuestMykadToggle } from '@/components/pms/reservations/guest-mykad-toggle';
import { useGuestMykadRow } from '@/components/pms/reservations/use-guest-mykad';
import type { MykadTargetControls } from '@/components/pms/reservations/use-guest-mykad';
import {
    ATTACHABLE_STATUSES,
    OPEN_STATUSES,
    profilePayload,
} from '@/components/pms/reservations/guest-rows';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import type { GuestMatchCriteria } from '@/hooks/use-guest-matches';
import { show as showGuest } from '@/routes/guests';
import { update as updateBooker } from '@/routes/reservations/booker';
import {
    replace as replaceGuest,
    store as storeGuest,
    update as updateGuest,
} from '@/routes/reservations/units/guests';

type Row = App.Data.Reservations.ReservationGuestData;
type Unit = App.Data.Reservations.ReservationUnitOptionData;
type Errors = Record<string, string | undefined>;

/** The columns of a row from `lg`: chevron and MyKad toggle, guest, phone, stays in, role and the menu. */
const COLUMNS =
    'lg:grid-cols-[4.25rem_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1fr)_2rem]';

/** The same without Stays in, for the Grouped view where the rail names the unit. */
const COLUMNS_NO_UNIT =
    'lg:grid-cols-[4.25rem_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_2rem]';

/** The columns of a table with no MyKad toggles: the first column holds only the chevron. */
const COLUMNS_NO_MYKAD =
    'lg:grid-cols-[2rem_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1fr)_2rem]';

const COLUMNS_NO_UNIT_NO_MYKAD =
    'lg:grid-cols-[2rem_minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_2rem]';

function columns(showUnit: boolean, withMykad: boolean): string {
    if (withMykad) {
        return showUnit ? COLUMNS : COLUMNS_NO_UNIT;
    }

    return showUnit ? COLUMNS_NO_MYKAD : COLUMNS_NO_UNIT_NO_MYKAD;
}

/** The fields of a draft row that sit in the main row. An error elsewhere opens the row. */
const MAIN_ROW_FIELDS = ['full_name', 'phone', 'stays_in', 'form', 'guest_id'];

export function GuestsHeader({
    showUnit = true,
    withMykad,
}: {
    showUnit?: boolean;
    /** Whether the rows have a MyKad toggle beside the chevron. */
    withMykad: boolean;
}) {
    return (
        <div
            className={`hidden gap-3 rounded-t-lg border-b bg-muted px-3 py-2 text-xs font-medium text-muted-foreground lg:grid ${columns(showUnit, withMykad)}`}
        >
            <span />
            <span>Guest</span>
            <span>Phone</span>
            {showUnit && <span>Stays in</span>}
            <span>Role</span>
            <span />
        </div>
    );
}

function RoleBadge({ role }: { role: string }) {
    if (role === 'Booker') {
        return (
            <Badge variant="secondary" className="bg-info/10 text-info">
                <BookUser aria-hidden />
                Booker
            </Badge>
        );
    }

    return (
        <Badge variant={role === 'Primary' ? 'default' : 'secondary'}>
            {role}
        </Badge>
    );
}

function Roles({ roles }: { roles: string[] }) {
    return (
        <span className="flex flex-wrap gap-1">
            {roles.length === 0 ? (
                <Badge variant="outline">Guest</Badge>
            ) : (
                roles.map((role) => <RoleBadge key={role} role={role} />)
            )}
        </span>
    );
}

/** The unit of a saved row, with the status when the unit is not open. */
function StaysIn({ row }: { row: Row }) {
    return (
        <span className="flex flex-wrap items-center gap-2">
            {row.unitLabel ?? 'Not staying'}
            {row.unitStatus &&
                !OPEN_STATUSES.includes(row.unitStatus.value) && (
                    <StatusBadge status={row.unitStatus} />
                )}
        </span>
    );
}

function RowMenu({
    row,
    canChange,
    canMove,
    onOpenCard,
    onBill,
    onReplace,
    onMove,
    onRemove,
}: {
    row: Row;
    /** Replace and Remove: an open unit, a saved guest and `reservations.manage`. */
    canChange: boolean;
    /** Move to unit, or Add to a unit for the booker who does not stay: another open unit to go to. */
    canMove: boolean;
    onOpenCard: (row: Row) => void;
    onBill: (row: Row) => void;
    onReplace: (row: Row) => void;
    onMove: (row: Row) => void;
    onRemove: (row: Row) => void;
}) {
    const open =
        row.unitStatus !== null && OPEN_STATUSES.includes(row.unitStatus.value);
    const hasCard = row.cardUnitGuestId !== null && open;
    const hasBill = row.canBill && row.guestId !== null;

    if (!hasCard && !hasBill && !canChange && !canMove) {
        return <span />;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                render={
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={`Actions for ${row.name}`}
                    />
                }
            >
                <MoreHorizontal />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-52">
                {hasCard && row.cardUnitGuestId !== null && (
                    <DropdownMenuGroup>
                        <DropdownMenuLabel>Registration</DropdownMenuLabel>
                        <DropdownMenuItem onClick={() => onOpenCard(row)}>
                            <IdCard />
                            Registration card
                        </DropdownMenuItem>
                    </DropdownMenuGroup>
                )}
                {hasCard && (hasBill || canChange || canMove) && (
                    <DropdownMenuSeparator />
                )}
                {hasBill && (
                    <DropdownMenuGroup>
                        <DropdownMenuLabel>Billing</DropdownMenuLabel>
                        <DropdownMenuItem onClick={() => onBill(row)}>
                            <Receipt />
                            Bill to this guest
                        </DropdownMenuItem>
                    </DropdownMenuGroup>
                )}
                {hasBill && (canChange || canMove) && <DropdownMenuSeparator />}
                {(canChange || canMove) && (
                    <DropdownMenuGroup>
                        <DropdownMenuLabel>Guest</DropdownMenuLabel>
                        {canChange && (
                            <DropdownMenuItem onClick={() => onReplace(row)}>
                                <Replace />
                                Replace guest
                            </DropdownMenuItem>
                        )}
                        {canMove && (
                            <DropdownMenuItem onClick={() => onMove(row)}>
                                <ArrowRightLeft />
                                {row.unitId === null
                                    ? 'Add to a unit'
                                    : 'Move to unit'}
                            </DropdownMenuItem>
                        )}
                        {canChange && (
                            <DropdownMenuItem
                                variant="destructive"
                                onClick={() => onRemove(row)}
                            >
                                <UserMinus />
                                Remove from unit
                            </DropdownMenuItem>
                        )}
                    </DropdownMenuGroup>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * A guest already on a unit, a unit with no guest, or the booker who does not stay. With `canEdit` the row opens to the
 * profile of the guest (the booker who does not stay saves through the reservation); the unit link never changes here. Save and Cancel show only after an edit.
 */
export function SavedGuestRow({
    rowId,
    reservationId,
    row,
    canViewDocuments,
    identityDocumentTypes,
    showUnit = true,
    canAdd,
    canEdit,
    canChange,
    canMove,
    mykadTarget,
    withMykad,
    countries,
    genders,
    locales,
    onAdd,
    onOpenCard,
    onBill,
    onReplace,
    onMove,
    onRemove,
    onDirtyChange,
}: {
    rowId: string;
    reservationId: number;
    row: Row;
    canViewDocuments: boolean;
    identityDocumentTypes: EnumOption[];
    /** False in the Grouped view, where the rail names the unit. */
    showUnit?: boolean;
    canAdd: boolean;
    canEdit: boolean;
    /** Replace and Remove in the menu: an open unit, a saved guest and `reservations.manage`. */
    canChange: boolean;
    /** Move to unit, or Add to a unit for the booker who does not stay: another open unit to go to. */
    canMove: boolean;
    mykadTarget: MykadTargetControls;
    /** Whether the table has MyKad toggles, so the first column fits one. The same for every row of a table. */
    withMykad: boolean;
    countries: EnumOption[];
    genders: EnumOption[];
    locales: EnumOption[];
    onAdd: (unitId: number) => void;
    onOpenCard: (row: Row) => void;
    onBill: (row: Row) => void;
    onReplace: (row: Row) => void;
    onMove: (row: Row) => void;
    onRemove: (row: Row) => void;
    onDirtyChange: (key: string, dirty: boolean) => void;
}) {
    const [base, setBase] = useState<BookingGuest | null>(() =>
        canEdit && row.guest !== null
            ? linkGuest(emptyGuest(), row.guest)
            : null,
    );
    const [identitySavedVersion, setIdentitySavedVersion] = useState(0);
    const [identity, setIdentity] = useState(() =>
        emptyGuestIdentity(
            row.guest?.profile.nationalityCode ?? null,
            row.documents[0],
        ),
    );
    const [values, setValues] = useState<BookingGuest | null>(base);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [open, setOpen] = useState(false);
    const dirty =
        values !== null &&
        base !== null &&
        (profileChanged(values, base) ||
            identity.identity_number !== '' ||
            identity.identity_document_id !== '');
    const hiddenError = Object.keys(errors).some(
        (field) => !['full_name', 'phone'].includes(field),
    );
    const mykad = useGuestMykadRow({
        rowKey: rowId,
        values: values === null ? null : { ...values, identity },
        target: mykadTarget,
        withIdentity: canViewDocuments,
        apply: ({ identity: scannedIdentity, ...fields }) => {
            setValues((current) =>
                current === null ? current : { ...current, ...fields },
            );
            if (scannedIdentity !== undefined) {
                setIdentity(scannedIdentity);
            }
        },
        onFilled: () => setOpen(true),
    });

    useEffect(() => {
        onDirtyChange(rowId, dirty);
    }, [dirty, onDirtyChange, rowId]);

    useEffect(() => () => onDirtyChange(rowId, false), [onDirtyChange, rowId]);

    // A unit with no guest.
    if (row.name === null) {
        const canAddHere =
            canAdd &&
            row.unitId !== null &&
            row.unitStatus !== null &&
            ATTACHABLE_STATUSES.includes(row.unitStatus.value);

        return (
            <div
                className={`grid items-center gap-3 p-3 text-muted-foreground ${columns(showUnit, withMykad)}`}
            >
                <span />
                <span>No guest yet</span>
                <span />
                {showUnit && (
                    <span className="text-foreground">
                        <StaysIn row={row} />
                    </span>
                )}
                <span />
                <span className="flex justify-end">
                    {canAddHere && row.unitId !== null && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => onAdd(row.unitId as number)}
                        >
                            Add
                        </Button>
                    )}
                </span>
            </div>
        );
    }

    const billing = row.billing !== null && (
        <span className="block text-xs text-muted-foreground">
            {row.billing}
        </span>
    );

    // Read only: no guests.manage, no guest data, or the booker who does not stay.
    if (!canEdit || values === null || base === null) {
        return (
            <div
                className={`grid items-start gap-3 p-3 ${columns(showUnit, withMykad)}`}
            >
                <span />
                <span>
                    {row.guestId !== null ? (
                        <Link
                            href={showGuest.url({ guest: row.guestId })}
                            className="font-medium underline-offset-4 hover:underline"
                        >
                            {row.name}
                        </Link>
                    ) : (
                        <span className="font-medium">{row.name}</span>
                    )}
                    {billing}
                </span>
                <span className="tabular-nums">{row.phone ?? ''}</span>
                {showUnit && <StaysIn row={row} />}
                <Roles roles={row.roles} />
                <RowMenu
                    row={row}
                    canChange={canChange}
                    canMove={canMove}
                    onOpenCard={onOpenCard}
                    onBill={onBill}
                    onReplace={onReplace}
                    onMove={onMove}
                    onRemove={onRemove}
                />
            </div>
        );
    }

    const save = () => {
        if (row.guestId === null) {
            return;
        }

        // The booker who does not stay has no unit, so the profile saves through the reservation.
        const url =
            row.unitId === null
                ? updateBooker.url({ reservation: reservationId })
                : updateGuest.url({
                      reservation: reservationId,
                      unit: row.unitId,
                      guestId: row.guestId,
                  });

        router.put(
            url,
            { ...profilePayload(values), ...identity },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (found) => setErrors(found),
                onSuccess: () => {
                    setIdentitySavedVersion((current) => current + 1);
                    setErrors({});
                    setBase(values);
                    setIdentity((current) => ({
                        ...current,
                        identity_number: '',
                        identity_document_id: '',
                    }));
                    mykad.forget();
                },
            },
        );
    };

    const cancel = () => {
        setValues(base);
        setIdentity(
            emptyGuestIdentity(
                row.guest?.profile.nationalityCode ?? null,
                row.documents[0],
            ),
        );
        setErrors({});
        mykad.forget();
    };

    const idPrefix = `guest-${rowId}`;

    return (
        <GuestAutocompleteField
            idPrefix={idPrefix}
            values={values}
            linked={values.guest}
            lockLink
            labelClassName={{ full_name: 'lg:sr-only', phone: 'lg:sr-only' }}
            nameBadges={
                <>
                    {values.guest?.isVip && <Badge>VIP</Badge>}
                    {values.guest?.isBlacklisted && (
                        <TriangleAlert
                            className="text-destructive"
                            role="img"
                            aria-label="Blacklisted"
                        />
                    )}
                </>
            }
            errors={{
                full_name: errors.full_name,
                phone: errors.phone,
                email: errors.email,
            }}
            onChange={(field, value) =>
                setValues((current) =>
                    current === null ? current : { ...current, [field]: value },
                )
            }
            onPick={() => undefined}
            onUnlink={() => undefined}
        >
            {(parts) => (
                <Collapsible
                    open={open || hiddenError}
                    onOpenChange={setOpen}
                    className="flex flex-col"
                >
                    <div
                        className={`grid items-start gap-3 p-3 ${columns(showUnit, withMykad)}`}
                    >
                        <div className="flex items-start gap-1">
                            <CollapsibleTrigger
                                render={
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        aria-label={`${open || hiddenError ? 'Hide' : 'Show'} the details of ${row.name}`}
                                        className="group/row"
                                    />
                                }
                            >
                                <ChevronRight className="transition-transform group-data-[panel-open]/row:rotate-90" />
                            </CollapsibleTrigger>
                            <GuestMykadToggle
                                label={row.name ?? 'this guest'}
                                state={mykad.state}
                                onPress={mykad.press}
                            />
                        </div>
                        <div className="flex flex-col gap-1">
                            {parts.name}
                            {billing}
                        </div>
                        {parts.phone}
                        {showUnit && (
                            <span className="lg:pt-1.5">
                                <StaysIn row={row} />
                            </span>
                        )}
                        <span className="lg:pt-1">
                            <Roles roles={row.roles} />
                        </span>
                        <RowMenu
                            row={row}
                            canChange={canChange}
                            canMove={canMove}
                            onOpenCard={onOpenCard}
                            onBill={onBill}
                            onReplace={onReplace}
                            onMove={onMove}
                            onRemove={onRemove}
                        />
                    </div>

                    <CollapsibleContent>
                        <div className="flex flex-col gap-4 px-3 pb-3 lg:px-14">
                            {parts.linked}
                            {dirty && (
                                <GuestSaveNote
                                    guest={{
                                        fullName: base.full_name,
                                        alsoUpdates:
                                            row.guest?.alsoUpdates ?? [],
                                    }}
                                    typedName={values.full_name}
                                    canChangeGuest={false}
                                />
                            )}
                            <div className="grid gap-4 sm:grid-cols-2">
                                {parts.email}
                                {canViewDocuments && row.guest !== null && (
                                    <GuestIdentityFields
                                        guestId={row.guest.id}
                                        savedVersion={identitySavedVersion}
                                        document={row.documents[0]}
                                        values={identity}
                                        types={identityDocumentTypes}
                                        errors={errors}
                                        disabled={processing}
                                        onRemoved={() => {
                                            setErrors({});
                                            mykad.forget();
                                        }}
                                        onChange={(patch) =>
                                            setIdentity((current) => ({
                                                ...current,
                                                ...patch,
                                            }))
                                        }
                                    />
                                )}
                            </div>
                            <GuestDetailsFields
                                columns={2}
                                idPrefix={`${idPrefix}-`}
                                values={values}
                                errors={errors}
                                onChange={(
                                    field: keyof GuestDetails,
                                    value: string,
                                ) =>
                                    setValues((current) =>
                                        current === null
                                            ? current
                                            : { ...current, [field]: value },
                                    )
                                }
                                countries={countries}
                                genders={genders}
                                locales={locales}
                            />
                            {dirty && (
                                <div className="flex justify-end gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={cancel}
                                        disabled={processing}
                                    >
                                        Cancel
                                    </Button>
                                    <Button
                                        type="button"
                                        onClick={save}
                                        disabled={processing}
                                        focusableWhenDisabled
                                    >
                                        {processing && <Spinner />}
                                        Save
                                    </Button>
                                </div>
                            )}
                        </div>
                    </CollapsibleContent>
                </Collapsible>
            )}
        </GuestAutocompleteField>
    );
}

/**
 * A guest being added. It opens expanded. Save creates the guest or links the picked one (and updates it when staff
 * changed it) and attaches it to the unit in one request; a refusal shows inline and writes nothing.
 */
export function DraftGuestRow({
    reservationId,
    draft,
    canViewDocuments,
    identityDocumentTypes,
    units,
    full,
    showUnit = true,
    replacing,
    canManageGuests,
    mykadTarget,
    withMykad,
    countries,
    genders,
    locales,
    onChange,
    onRemove,
}: {
    reservationId: number;
    draft: BookingGuest;
    canViewDocuments: boolean;
    identityDocumentTypes: EnumOption[];
    units: Unit[];
    full: Set<number>;
    /** False in the Grouped view: the unit is the open one and Stays in is not shown. */
    showUnit?: boolean;
    /** Set when the row replaces a saved guest: Save runs the replace route and the guest keeps the unit. */
    replacing?: {
        unitId: number;
        guestId: number;
        name: string;
        unitLabel: string;
    };
    canManageGuests: boolean;
    mykadTarget: MykadTargetControls;
    /** Whether the table has MyKad toggles, so the first column fits one. The same for every row of a table. */
    withMykad: boolean;
    countries: EnumOption[];
    genders: EnumOption[];
    locales: EnumOption[];
    onChange: (patch: Partial<BookingGuest> | BookingGuest) => void;
    onRemove: () => void;
}) {
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [checked, setChecked] = useState<GuestMatchCriteria>({});
    const [dismissed, setDismissed] = useState('');
    const [open, setOpen] = useState(true);
    const criteria = JSON.stringify(checked);
    const hiddenError = Object.keys(errors).some(
        (field) => !MAIN_ROW_FIELDS.includes(field),
    );
    // The rename warning is in the expanded part, so a renamed guest keeps the row open.
    const renamed =
        draft.guest !== null &&
        guestRenamed(draft.guest.fullName, draft.full_name);
    const expanded = open || hiddenError || renamed;
    const picked = units.find((unit) => String(unit.id) === draft.stays_in);
    const label = draft.full_name.trim() || 'new guest';
    const mykad = useGuestMykadRow({
        rowKey: draft.key,
        values: draft,
        target: mykadTarget,
        withIdentity: canViewDocuments,
        apply: onChange,
        onFilled: () => setOpen(true),
    });

    const checkForDuplicates = () => {
        if (draft.guest === null) {
            setChecked({
                name: draft.full_name,
                email: draft.email,
                phone: draft.phone,
                date_of_birth: draft.date_of_birth,
            });
        }
    };

    const save = () => {
        if (replacing === undefined && draft.stays_in === '') {
            setErrors({ stays_in: 'Choose the unit this guest stays in.' });

            return;
        }

        const {
            stays_in: _unit,
            guest_id: _id,
            ...body
        } = guestsPayload([draft], canManageGuests)[0] as Record<
            string,
            unknown
        >;

        router.post(
            replacing === undefined
                ? storeGuest.url({
                      reservation: reservationId,
                      unit: Number(draft.stays_in),
                  })
                : replaceGuest.url({
                      reservation: reservationId,
                      unit: replacing.unitId,
                      guestId: replacing.guestId,
                  }),
            { ...body, guest_id: draft.guest?.id ?? null },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (found) => setErrors(found),
                onSuccess: onRemove,
            },
        );
    };

    return (
        <GuestAutocompleteField
            idPrefix={`draft-${draft.key}`}
            values={draft}
            linked={draft.guest}
            existingOnly={!canManageGuests}
            labelClassName={{ full_name: 'lg:sr-only', phone: 'lg:sr-only' }}
            nameBadges={
                <>
                    {draft.guest !== null && (
                        <Badge variant="outline">Existing</Badge>
                    )}
                    {draft.guest === null && draft.full_name.trim() !== '' && (
                        <Badge variant="outline">New</Badge>
                    )}
                    {draft.guest?.isVip && <Badge>VIP</Badge>}
                    {(draft.guest?.isBlacklisted ||
                        (draft.guest?.blacklistedAt.length ?? 0) > 0) && (
                        <TriangleAlert
                            className="text-destructive"
                            role="img"
                            aria-label="Blacklisted"
                        />
                    )}
                </>
            }
            errors={{
                full_name: errors.full_name,
                phone: errors.phone,
                email: errors.email,
                guest_id: errors.guest_id,
            }}
            onChange={(field, value) => onChange({ [field]: value })}
            onPick={(guest) => {
                mykad.forget();
                onChange(linkGuest(draft, guest));
            }}
            onUnlink={() => onChange(unlinkGuest(draft))}
            onLeave={checkForDuplicates}
        >
            {(parts) => (
                <Collapsible
                    open={expanded}
                    onOpenChange={setOpen}
                    className="flex flex-col bg-muted/20"
                >
                    <div
                        className={`grid items-start gap-3 p-3 ${columns(showUnit, withMykad)}`}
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
                        {showUnit && (
                            <Field
                                data-invalid={
                                    !!(errors.stays_in || errors.form)
                                }
                            >
                                <FieldLabel
                                    htmlFor={`draft-${draft.key}-stays_in`}
                                    className="lg:sr-only"
                                >
                                    Stays in
                                </FieldLabel>
                                <EnumSelect
                                    id={`draft-${draft.key}-stays_in`}
                                    placeholder="Select a unit"
                                    options={units.map((unit) => ({
                                        value: String(unit.id),
                                        label:
                                            unit.status.value === 'checked_out'
                                                ? `${unit.label} · Checked out`
                                                : unit.label,
                                        disabled:
                                            full.has(unit.id) &&
                                            String(unit.id) !== draft.stays_in,
                                    }))}
                                    value={draft.stays_in}
                                    onValueChange={(value) =>
                                        onChange({ stays_in: value })
                                    }
                                    aria-invalid={
                                        !!(errors.stays_in || errors.form)
                                    }
                                />
                                <FieldError>
                                    {errors.stays_in ?? errors.form}
                                </FieldError>
                                {picked?.status.value === 'checked_out' && (
                                    <FieldDescription>
                                        This stay has ended. Adding a guest
                                        changes no charges.
                                    </FieldDescription>
                                )}
                            </Field>
                        )}
                        <span />
                        <div className="flex items-start justify-end">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                aria-label={`Discard ${label}`}
                                onClick={onRemove}
                            >
                                <X />
                            </Button>
                        </div>
                    </div>

                    <CollapsibleContent>
                        <div className="flex flex-col gap-4 px-3 pb-3 lg:px-14">
                            {replacing !== undefined && (
                                <FieldDescription>
                                    Replacing {replacing.name} on{' '}
                                    {replacing.unitLabel}. The unit and the
                                    Primary role stay.
                                </FieldDescription>
                            )}
                            {!showUnit && (errors.stays_in || errors.form) && (
                                <FieldError>
                                    {errors.stays_in ?? errors.form}
                                </FieldError>
                            )}
                            {!showUnit &&
                                picked?.status.value === 'checked_out' && (
                                    <FieldDescription>
                                        This stay has ended. Adding a guest
                                        changes no charges.
                                    </FieldDescription>
                                )}
                            {parts.linked}
                            {parts.notes}

                            {canManageGuests &&
                                draft.guest !== null &&
                                pickedFrom(draft.guest) !== null && (
                                    <DuplicateWarning
                                        picked
                                        criteria={pickedCriteria(draft.guest)}
                                        onUse={(match) => {
                                            mykad.forget();
                                            onChange(linkGuest(draft, match));
                                        }}
                                    />
                                )}
                            {canManageGuests &&
                                draft.guest !== null &&
                                (guestEdited(draft) ||
                                    pickedFrom(draft.guest) !== null) && (
                                    <GuestSaveNote
                                        guest={draft.guest}
                                        typedName={draft.full_name}
                                        adding={
                                            pickedFrom(draft.guest) !== null
                                        }
                                        edited={guestEdited(draft)}
                                    />
                                )}
                            <FieldError>{errors.update_profile}</FieldError>

                            {!canManageGuests && (
                                <div className="max-w-sm">{parts.email}</div>
                            )}
                            {canManageGuests && (
                                <GuestDetailsFields
                                    columns={3}
                                    leading={
                                        <>
                                            {parts.email}
                                            {canViewDocuments && (
                                                <GuestIdentityFields
                                                    guestId={
                                                        pickedFrom(
                                                            draft.guest,
                                                        ) === null
                                                            ? (draft.guest
                                                                  ?.id ?? null)
                                                            : null
                                                    }
                                                    values={
                                                        draft.identity ??
                                                        emptyGuestIdentity(
                                                            draft.nationality_code,
                                                        )
                                                    }
                                                    types={
                                                        identityDocumentTypes
                                                    }
                                                    errors={errors}
                                                    disabled={processing}
                                                    onChange={(patch) =>
                                                        onChange({
                                                            identity: {
                                                                ...(draft.identity ??
                                                                    emptyGuestIdentity(
                                                                        draft.nationality_code,
                                                                    )),
                                                                ...patch,
                                                            },
                                                        })
                                                    }
                                                />
                                            )}
                                        </>
                                    }
                                    idPrefix={`draft-${draft.key}-`}
                                    values={draft}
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

                            {draft.guest === null &&
                                canManageGuests &&
                                criteria !== dismissed && (
                                    <DuplicateWarning
                                        criteria={checked}
                                        onUse={(match) => {
                                            mykad.forget();
                                            onChange(linkGuest(draft, match));
                                        }}
                                        onDismiss={() => setDismissed(criteria)}
                                    />
                                )}

                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onRemove}
                                    disabled={processing}
                                >
                                    {replacing === undefined
                                        ? 'Discard'
                                        : 'Cancel'}
                                </Button>
                                <Button
                                    type="button"
                                    onClick={save}
                                    disabled={processing}
                                    focusableWhenDisabled
                                >
                                    {processing && <Spinner />}
                                    Save
                                </Button>
                            </div>
                        </div>
                    </CollapsibleContent>
                </Collapsible>
            )}
        </GuestAutocompleteField>
    );
}
