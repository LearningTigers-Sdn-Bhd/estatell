import { Link, router } from '@inertiajs/react';
import {
    BedDouble,
    Bus,
    CalendarDays,
    Info,
    Pencil,
    ReceiptText,
    Ship,
    StickyNote,
    Tag,
    User,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { DateText } from '@/components/pms/date-text';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { Badge } from '@/components/ui/badge';
import { MoneyText } from '@/components/pms/money-text';
import { ChangeBoatTripDialog } from '@/components/pms/reservations/change-boat-trip-dialog';
import { ChangeGuestsDialog } from '@/components/pms/reservations/change-guests-dialog';
import { ChangeNightPriceDialog } from '@/components/pms/reservations/change-night-price-dialog';
import { DoorCards } from '@/components/pms/reservations/door-cards';
import { DoorPins } from '@/components/pms/reservations/door-pins';
import { KeyCards } from '@/components/pms/reservations/key-cards';
import { RoomQrCard } from '@/components/pms/reservations/room-qr-card';
import type { RoomQrData } from '@/components/pms/reservations/room-qr-card';
import { ReservationRemarksStrip } from '@/components/pms/reservations/reservation-remarks-strip';
import { UnitNotesDialog } from '@/components/pms/reservations/unit-notes-dialog';
import { UnitActionsMenu } from '@/components/pms/reservations/unit-actions-menu';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { show as showGuest } from '@/routes/guests';
import { show, transport } from '@/routes/reservations';

type UnitOption = App.Data.Reservations.ReservationUnitOptionData;
type Unit = App.Data.Reservations.ReservationUnitData;

function unitUrl(reservationId: number, unitId: number): string {
    return show.url(
        { reservation: reservationId },
        { query: { unit: unitId } },
    );
}

function roomText(unit: Unit, autoAssignRooms: boolean): string {
    if (unit.assigned.length === 0) {
        return autoAssignRooms ? 'Assigned when you check in' : 'Not assigned';
    }

    if (unit.assigned.length === 1 && unit.allNightsAssigned) {
        return `${unit.assigned[0]} (all nights)`;
    }

    return `${unit.assigned.join(', ')} (changes during the stay)`;
}

function guestsText(unit: Unit): string {
    const adults = `${unit.adults} ${unit.adults === 1 ? 'adult' : 'adults'}`;

    if (unit.children === 0) {
        return adults;
    }

    const children = `${unit.children} ${unit.children === 1 ? 'child' : 'children'}`;

    return `${adults}, ${children} (${unit.childAges.join(', ')})`;
}

function Detail({
    icon: Icon,
    label,
    children,
}: {
    icon: LucideIcon;
    label: string;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center gap-x-2">
            <span className="flex items-center gap-1.5 text-muted-foreground">
                <Icon aria-hidden className="size-4" />
                {label}
            </span>
            <span className="flex flex-wrap items-center gap-1">
                {children}
            </span>
        </div>
    );
}

/**
 * The Units tab list: Choose unit as a select below `lg` and a stack of links from `lg`.
 */
export function UnitsList({
    reservationId,
    units,
    activeUnitId,
    autoAssignRooms,
}: {
    reservationId: number;
    units: UnitOption[];
    activeUnitId: number;
    autoAssignRooms: boolean;
}) {
    return (
        <>
            <div className="lg:hidden">
                <EnumSelect
                    aria-label="Choose unit"
                    options={units.map((option) => ({
                        value: String(option.id),
                        label: `${option.label} · ${option.status.label} · ${option.primaryGuest ?? 'No primary guest'} · ${option.occupancy}`,
                    }))}
                    value={String(activeUnitId)}
                    onValueChange={(value) =>
                        router.get(
                            unitUrl(reservationId, Number(value)),
                            {},
                            {
                                preserveScroll: true,
                                preserveState: true,
                                replace: true,
                            },
                        )
                    }
                />
            </div>
            <nav
                aria-label="Choose unit"
                className="hidden flex-col gap-1 lg:flex"
            >
                {units.map((option) => (
                    <Link
                        key={option.id}
                        href={unitUrl(reservationId, option.id)}
                        preserveScroll
                        preserveState
                        aria-current={
                            option.id === activeUnitId ? 'true' : undefined
                        }
                        className={cn(
                            'flex min-w-0 flex-col rounded-lg border px-3 py-2 text-sm text-foreground hover:bg-muted',
                            option.id === activeUnitId &&
                                'border-primary bg-muted',
                        )}
                    >
                        <span className="font-medium break-words">
                            {option.roomType}
                        </span>
                        <span
                            className={cn(
                                'mt-1 line-clamp-2 break-words',
                                option.primaryGuest === null && 'italic',
                            )}
                            title={option.primaryGuest ?? undefined}
                        >
                            {option.primaryGuest ?? 'No primary guest'}
                        </span>
                        <span className="mt-2 flex flex-col gap-1.5 border-t pt-2 text-xs">
                            <span className="flex items-center gap-1.5 tabular-nums">
                                <Users
                                    aria-hidden
                                    className="size-3.5 shrink-0"
                                />
                                {option.occupancy}
                            </span>
                            <span className="flex items-center justify-between gap-2">
                                <span className="flex min-w-0 items-center gap-1.5">
                                    <BedDouble
                                        aria-hidden
                                        className="size-3.5 shrink-0"
                                    />
                                    <span className="truncate">
                                        {option.assigned ??
                                            (autoAssignRooms
                                                ? 'At check-in'
                                                : 'Not assigned')}
                                    </span>
                                </span>
                                <span className="shrink-0">
                                    <StatusBadge status={option.status} />
                                </span>
                            </span>
                        </span>
                    </Link>
                ))}
            </nav>
        </>
    );
}

/** An amount with tax, or words when the server could not work the tax out. */
function AmountWithTax({
    amount,
    currency,
    plain,
}: {
    amount: string | null;
    currency: App.Data.Property.CurrencyData | null;
    plain?: boolean;
}) {
    return amount === null ? (
        <span className="text-muted-foreground">Not available</span>
    ) : (
        <MoneyText amount={amount} currency={currency} plain={plain} />
    );
}

/**
 * The Units tab: the panel of the open unit. The unit list is a separate slot of the workspace. `viewToggle` (the
 * All / Grouped toggle of a group) sits above the panel when there is one; `summaryToggle` ends the unit's header row,
 * so a one-unit reservation has no empty row on top. `showStatus` is false for a one-unit reservation, whose status
 * the page header already shows.
 */
export function UnitsTab({
    reservationId,
    unit,
    units,
    viewToggle,
    summaryToggle,
    showStatus = true,
    doorPins,
    keyCards,
    roomQr = null,
    lockProviders = [],
    autoAssignRooms,
    canWaiveFees,
    canOverrideRestrictions,
    paymentOptions,
    currency,
    hasBoats,
    boatDepartures,
    remarkKinds,
}: {
    reservationId: number;
    unit: Unit | null;
    /** Every unit of the reservation, for Change dates. */
    units: UnitOption[];
    viewToggle?: ReactNode;
    summaryToggle?: ReactNode;
    showStatus?: boolean;
    doorPins: App.Data.DoorLocks.UnitDoorPinsData | null;
    keyCards: App.Data.Keyport.UnitKeyCardsData | null;
    roomQr?: RoomQrData | null;
    lockProviders?: string[];
    autoAssignRooms: boolean;
    canWaiveFees: boolean;
    canOverrideRestrictions: boolean;
    paymentOptions?: App.Data.Payments.PaymentFormOptionsData;
    currency: App.Data.Property.CurrencyData | null;
    hasBoats: boolean;
    boatDepartures?: App.Data.Boats.BoatDepartureOptionData[];
    remarkKinds: EnumOption[];
}) {
    const [ticked, setTicked] = useState<number[]>([]);
    const [changingPrice, setChangingPrice] = useState(false);
    const [changingGuests, setChangingGuests] = useState(false);
    const [editingNotes, setEditingNotes] = useState(false);
    const [boatChange, setBoatChange] = useState<{
        direction: App.Enums.TransportDirection;
        open: boolean;
    }>({ direction: 'in', open: false });

    if (unit === null) {
        return <p className="text-sm text-muted-foreground">No units.</p>;
    }

    const taxAmounts = unit.taxAmounts;
    const currencyLabel = currency ? ` (${currency.code})` : '';
    const hasNotes = unit.notes !== null || unit.remarks.length > 0;
    const nightIds = unit.nights.map((night) => night.id);
    const tickedNow = ticked.filter((id) => nightIds.includes(id));
    const allTicked =
        nightIds.length > 0 && tickedNow.length === nightIds.length;

    return (
        <div className="flex flex-col gap-4">
            {viewToggle !== undefined && <div>{viewToggle}</div>}
            <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 ps-3">
                <h2 className="min-w-0 font-heading text-base font-medium">
                    {unit.roomType} · {unit.ratePlan}
                </h2>
                <div className="flex items-center gap-2">
                    {showStatus && <StatusBadge status={unit.status} />}
                    {unit.canChangePrice && (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setChangingPrice(true)}
                        >
                            <Tag data-icon="inline-start" />
                            Change price
                        </Button>
                    )}
                    <UnitActionsMenu
                        reservationId={reservationId}
                        unit={unit}
                        units={units}
                        canWaiveFees={canWaiveFees}
                        canOverrideRestrictions={canOverrideRestrictions}
                        paymentOptions={paymentOptions}
                        currency={currency}
                    />
                    {summaryToggle}
                </div>
            </div>
            <div className="flex flex-col gap-2 ps-3 text-sm">
                <Detail icon={CalendarDays} label="Stay">
                    {unit.stayLabel === null ? (
                        <>
                            <DateText date={unit.arrival} /> {unit.arrivalTime}{' '}
                            → <DateText date={unit.departure} />{' '}
                            {unit.departureTime} · {unit.nightCount}{' '}
                            {unit.nightCount === 1 ? 'night' : 'nights'}
                        </>
                    ) : (
                        <>
                            <DateText date={unit.arrival} /> {unit.arrivalTime}–
                            {unit.departureTime} · {unit.stayLabel}
                        </>
                    )}
                </Detail>
                {hasBoats && unit.stayType !== 'day_use' && (
                    <Detail icon={Ship} label="Boat">
                        {(['in', 'out'] as const).map((direction, index) => {
                            const trip =
                                direction === 'in' ? unit.boatIn : unit.boatOut;
                            const canSet =
                                direction === 'in'
                                    ? unit.canSetBoatIn
                                    : unit.canSetBoatOut;
                            const name = direction === 'in' ? 'In' : 'Out';

                            return (
                                <span
                                    key={direction}
                                    className="flex items-center gap-1"
                                >
                                    {index > 0 && (
                                        <span className="pe-1 text-muted-foreground">
                                            ·
                                        </span>
                                    )}
                                    <span className="text-muted-foreground">
                                        {name}
                                    </span>
                                    {trip === null ? (
                                        <span className="text-muted-foreground">
                                            Not set
                                        </span>
                                    ) : (
                                        <Tooltip>
                                            <TooltipTrigger
                                                render={
                                                    <span className="tabular-nums" />
                                                }
                                            >
                                                {trip.short}
                                                {!trip.departureAvailable &&
                                                    trip.boatDepartureId !==
                                                        null && (
                                                        <span className="text-warning-text">
                                                            {' '}
                                                            · unavailable
                                                        </span>
                                                    )}
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                {trip.summary}
                                            </TooltipContent>
                                        </Tooltip>
                                    )}
                                    {canSet && (
                                        <Button
                                            variant="ghost"
                                            size="icon-xs"
                                            aria-label={`Change boat ${direction}`}
                                            title={`Change boat ${direction}`}
                                            onClick={() =>
                                                setBoatChange({
                                                    direction,
                                                    open: true,
                                                })
                                            }
                                        >
                                            <Pencil />
                                        </Button>
                                    )}
                                </span>
                            );
                        })}
                    </Detail>
                )}
                {(unit.transferIn !== null || unit.transferOut !== null) && (
                    <Detail icon={Bus} label="Transfer">
                        <span className="flex items-center gap-1">
                            <span className="text-muted-foreground">In</span>
                            <span
                                className={
                                    unit.transferIn === null
                                        ? 'text-muted-foreground'
                                        : 'tabular-nums'
                                }
                            >
                                {unit.transferIn ?? 'Not set'}
                            </span>
                            <span className="px-1 text-muted-foreground">
                                ·
                            </span>
                            <span className="text-muted-foreground">Out</span>
                            <span
                                className={
                                    unit.transferOut === null
                                        ? 'text-muted-foreground'
                                        : 'tabular-nums'
                                }
                            >
                                {unit.transferOut ?? 'Not set'}
                            </span>
                            <Link
                                href={transport.url({
                                    reservation: reservationId,
                                })}
                                className={buttonVariants({
                                    variant: 'ghost',
                                    size: 'icon-xs',
                                })}
                                aria-label="Change transfers on the Transport tab"
                                title="Change transfers on the Transport tab"
                            >
                                <Pencil />
                            </Link>
                        </span>
                    </Detail>
                )}
                <div className="flex flex-wrap gap-x-6 gap-y-2">
                    <Detail icon={BedDouble} label="Room">
                        <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span>{roomText(unit, autoAssignRooms)}</span>
                            {lockProviders.map((provider) => (
                                <Badge key={provider} variant="outline">
                                    {provider}
                                </Badge>
                            ))}
                        </div>
                    </Detail>
                    <Detail icon={Users} label="Guests">
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span>{guestsText(unit)}</span>
                            {unit.canChangeGuests && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setChangingGuests(true)}
                                >
                                    Change
                                </Button>
                            )}
                        </div>
                    </Detail>
                </div>
                {unit.taxWaivers.length > 0 && (
                    <Detail icon={ReceiptText} label="Tax">
                        {unit.taxWaivers.map((waiver, index) => (
                            <span key={waiver.taxId}>
                                {index > 0 && (
                                    <span className="pe-1 text-muted-foreground">
                                        ·
                                    </span>
                                )}
                                {waiver.taxName}:{' '}
                                <span className="text-muted-foreground">
                                    {waiver.summary}
                                </span>
                            </span>
                        ))}
                    </Detail>
                )}
                {doorPins !== null && (
                    <DoorPins
                        pins={doorPins}
                        reservationId={reservationId}
                        unitId={unit.id}
                    />
                )}
                {doorPins !== null &&
                    (doorPins.canAddCard || doorPins.cards.length > 0) && (
                        <DoorCards
                            cards={doorPins.cards}
                            reservationId={reservationId}
                            unitId={unit.id}
                        />
                    )}
                {keyCards !== null && (
                    <KeyCards
                        cards={keyCards}
                        reservationId={reservationId}
                        unitId={unit.id}
                    />
                )}
                {roomQr !== null && <RoomQrCard roomQr={roomQr} />}
                <Detail icon={User} label="Primary">
                    {unit.primaryGuest === null ? (
                        <span className="text-muted-foreground">
                            No primary guest
                        </span>
                    ) : unit.primaryGuestId !== null ? (
                        <Link
                            href={showGuest.url({
                                guest: unit.primaryGuestId,
                            })}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="underline underline-offset-4"
                        >
                            {unit.primaryGuest}
                        </Link>
                    ) : (
                        unit.primaryGuest
                    )}
                </Detail>
                {/* A booking of one room has its notes on the whole booking. */}
                {(units.length > 1 || hasNotes) && (
                    <div className="flex flex-col gap-2">
                        <Detail icon={StickyNote} label="Room notes">
                            <span className="whitespace-pre-line">
                                {unit.notes ?? (
                                    <span className="text-muted-foreground">
                                        {hasNotes ? '' : 'None'}
                                    </span>
                                )}
                            </span>
                            {unit.canEditRemarks && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setEditingNotes(true)}
                                >
                                    {hasNotes ? 'Edit' : 'Add'}
                                </Button>
                            )}
                        </Detail>
                        <ReservationRemarksStrip
                            label="Room remarks"
                            remarks={unit.remarks}
                        />
                    </div>
                )}
            </div>
            {unit.canEditRemarks && (
                <UnitNotesDialog
                    open={editingNotes}
                    onOpenChange={setEditingNotes}
                    reservationId={reservationId}
                    unit={{
                        id: unit.id,
                        place: unit.assigned.join(', ') || unit.roomType,
                        primaryGuest: unit.primaryGuest,
                        notes: unit.notes,
                        remarks: unit.remarks,
                    }}
                    remarkKinds={remarkKinds}
                />
            )}
            {unit.stayType === 'day_use' ? (
                <div className="flex items-center justify-between gap-4 rounded-xl border px-4 py-3 text-sm">
                    <span>
                        {unit.stayLabel} · {unit.ratePlan}
                    </span>
                    {taxAmounts === null ? (
                        <span className="font-medium">
                            <MoneyText
                                amount={unit.total}
                                currency={currency}
                            />
                        </span>
                    ) : (
                        <dl className="grid grid-cols-[auto_auto] gap-x-3 gap-y-1 text-right">
                            <dt className="text-muted-foreground">
                                {taxAmounts.excludingLabel}
                            </dt>
                            <dd className="font-medium">
                                <MoneyText
                                    amount={taxAmounts.excluding}
                                    currency={currency}
                                />
                            </dd>
                            <dt className="text-muted-foreground">
                                {taxAmounts.includingLabel}
                            </dt>
                            <dd className="font-medium">
                                <AmountWithTax
                                    amount={taxAmounts.including}
                                    currency={currency}
                                />
                            </dd>
                        </dl>
                    )}
                </div>
            ) : (
                <div className="@container overflow-hidden rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                {unit.canChangePrice && (
                                    <TableHead className="w-10">
                                        <Checkbox
                                            aria-label="Tick every night"
                                            checked={allTicked}
                                            onCheckedChange={(checked) =>
                                                setTicked(
                                                    checked ? nightIds : [],
                                                )
                                            }
                                        />
                                    </TableHead>
                                )}
                                <TableHead>Night</TableHead>
                                <TableHead className="hidden @2xl:table-cell">
                                    Room
                                </TableHead>
                                <TableHead className="hidden @2xl:table-cell">
                                    Rate
                                </TableHead>
                                {taxAmounts === null ? (
                                    <TableHead className="text-right">
                                        Amount
                                    </TableHead>
                                ) : (
                                    <>
                                        <TableHead className="py-2 text-right @2xl:py-0">
                                            {taxAmounts.excludingLabel}
                                            <span className="block font-normal text-muted-foreground @2xl:inline @2xl:font-medium @2xl:text-foreground">
                                                {currencyLabel}
                                            </span>
                                        </TableHead>
                                        <TableHead className="py-2 text-right @2xl:py-0">
                                            {taxAmounts.includingLabel}
                                            <span className="block font-normal text-muted-foreground @2xl:inline @2xl:font-medium @2xl:text-foreground">
                                                {currencyLabel}
                                            </span>
                                        </TableHead>
                                    </>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {unit.nights.map((night) => (
                                <TableRow key={night.id}>
                                    {unit.canChangePrice && (
                                        <TableCell>
                                            <Checkbox
                                                aria-label={`Tick ${night.date}`}
                                                checked={tickedNow.includes(
                                                    night.id,
                                                )}
                                                onCheckedChange={(checked) =>
                                                    setTicked(
                                                        checked
                                                            ? [
                                                                  ...tickedNow,
                                                                  night.id,
                                                              ]
                                                            : tickedNow.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      night.id,
                                                              ),
                                                    )
                                                }
                                            />
                                        </TableCell>
                                    )}
                                    <TableCell>
                                        <DateText date={night.date} />
                                        {night.isCharged && (
                                            <span className="ms-2 hidden text-xs text-muted-foreground @2xl:inline">
                                                Charged
                                            </span>
                                        )}
                                        <span className="block text-xs whitespace-normal text-muted-foreground @2xl:hidden">
                                            {[
                                                night.isCharged
                                                    ? 'Charged'
                                                    : null,
                                                night.assigned ?? 'Unassigned',
                                                night.ratePlan,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </TableCell>
                                    <TableCell className="hidden @2xl:table-cell">
                                        {night.assigned ?? (
                                            <Badge variant="outline">
                                                Unassigned
                                            </Badge>
                                        )}
                                    </TableCell>
                                    <TableCell className="hidden @2xl:table-cell">
                                        {night.ratePlan}
                                    </TableCell>
                                    {taxAmounts === null ? (
                                        <TableCell className="text-right">
                                            <MoneyText
                                                amount={night.amount}
                                                currency={currency}
                                            />
                                        </TableCell>
                                    ) : (
                                        <>
                                            <TableCell className="text-right">
                                                <MoneyText
                                                    amount={
                                                        night.excluding ??
                                                        night.amount
                                                    }
                                                    currency={currency}
                                                    plain
                                                />
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <AmountWithTax
                                                    amount={night.including}
                                                    currency={currency}
                                                    plain
                                                />
                                            </TableCell>
                                        </>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell
                                    colSpan={unit.canChangePrice ? 2 : 1}
                                >
                                    Total
                                </TableCell>
                                <TableCell
                                    colSpan={2}
                                    className="hidden @2xl:table-cell"
                                />
                                {taxAmounts === null ? (
                                    <TableCell className="text-right">
                                        <MoneyText
                                            amount={unit.total}
                                            currency={currency}
                                        />
                                    </TableCell>
                                ) : (
                                    <>
                                        <TableCell className="text-right">
                                            <MoneyText
                                                amount={taxAmounts.excluding}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <AmountWithTax
                                                amount={taxAmounts.including}
                                                currency={currency}
                                                plain
                                            />
                                        </TableCell>
                                    </>
                                )}
                            </TableRow>
                        </TableFooter>
                    </Table>
                </div>
            )}
            {unit.hasPriceOverride && (
                <p className="flex items-start gap-2 text-sm text-muted-foreground">
                    <Info aria-hidden className="mt-0.5 size-4 shrink-0" />
                    <span>
                        Price override
                        {unit.priceOverrideBy
                            ? ` by ${unit.priceOverrideBy}`
                            : ''}
                        {unit.priceOverrideReason !== null
                            ? `: “${unit.priceOverrideReason}”`
                            : ''}
                    </span>
                </p>
            )}
            {hasBoats &&
                unit.stayType !== 'day_use' &&
                (unit.canSetBoatIn || unit.canSetBoatOut) && (
                    <ChangeBoatTripDialog
                        open={boatChange.open}
                        onOpenChange={(open) =>
                            setBoatChange((current) => ({ ...current, open }))
                        }
                        reservationId={reservationId}
                        unit={unit}
                        direction={boatChange.direction}
                        departures={boatDepartures}
                    />
                )}
            {unit.canChangeGuests && (
                <ChangeGuestsDialog
                    open={changingGuests}
                    onOpenChange={setChangingGuests}
                    reservationId={reservationId}
                    unit={unit}
                    canChangePrice={unit.canChangePrice}
                    currency={currency}
                />
            )}
            {unit.canChangePrice && (
                <ChangeNightPriceDialog
                    open={changingPrice}
                    onOpenChange={(open) => {
                        setChangingPrice(open);

                        if (!open) {
                            setTicked([]);
                        }
                    }}
                    reservationId={reservationId}
                    unitId={unit.id}
                    title={unit.roomType}
                    description={unit.primaryGuest}
                    initialNightIds={tickedNow}
                    currency={currency}
                />
            )}
        </div>
    );
}
