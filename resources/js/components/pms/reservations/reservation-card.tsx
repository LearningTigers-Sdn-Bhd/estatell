import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import {
    Baby,
    Building2,
    BedDouble,
    Ellipsis,
    Package,
    Ship,
    SprayCan,
    User,
    Utensils,
    UtensilsCrossed,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { BookingSourceBadge } from '@/components/pms/booking-source-badge';
import { DateText } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import { RoomTotalLabel } from '@/components/pms/room-total-label';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import {
    ReservationMarkers,
    ReservationPackageLine,
    ExternalReference,
    reservationSubtitle,
} from './reservation-parts';
import { RoomBox } from './room-box';
import { bookerUrl, reservationUrl } from './reservation-url';

type Item = App.Data.Reservations.ReservationListItemData;

/**
 * One reservation as a card: room box, title with markers, the reference and booking date, stay strip, status and
 * occupancy, what was booked (room types, the package, the channel reference) as one-line rows, the dietary remark when
 * there is one, and the money strip (Room total, Paid, Balance).
 * The title is a stretched link that opens the reservation, or with `onOpen` a stretched button (group mode opens its
 * side panel). A group-mode card names its property before the booking date. `fields` holds the visible layout fields: the room box, the
 * source badge, the Balance cell, the company (a line under the stay strip), the meal plan and each remark follow them. The Dietary line shows on
 * the Diet tab (`withDietary`) even when hidden. In a list with one card per room, the booking's money shows on one card and the
 * others say where it is (`billedTo`).
 */
export function ReservationCard({
    reservation,
    fields,
    withDietary = false,
    onOpen,
}: {
    reservation: Item;
    fields: ReadonlySet<string>;
    withDietary?: boolean;
    onOpen?: () => void;
}) {
    const remarks: {
        key: string;
        label: string;
        icon: LucideIcon;
        text: string | null;
    }[] = [
        {
            key: 'meal_plan',
            label: 'Meal plan',
            icon: UtensilsCrossed,
            text: reservation.mealPlan,
        },
        {
            key: 'housekeeping_remarks',
            label: 'Housekeeping remarks',
            icon: SprayCan,
            text: reservation.housekeepingRemarks,
        },
        {
            key: 'package_remarks',
            label: 'Package remarks',
            icon: Package,
            text: reservation.packageRemarks,
        },
        {
            key: 'payment_remarks',
            label: 'Payment remarks',
            icon: Wallet,
            text: reservation.paymentRemarks,
        },
    ];
    const showsDietary =
        reservation.dietary !== null &&
        (withDietary || fields.has('dietary_remarks'));
    const showsBalance = fields.has('balance');

    return (
        <Card
            size="sm"
            className={cn(
                'relative h-full transition-shadow hover:ring-foreground/30 has-[a:focus-visible]:ring-2 has-[a:focus-visible]:ring-ring data-[size=sm]:[--card-spacing:--spacing(2.5)] motion-reduce:transition-none',
                reservation.isCancelled && 'bg-muted/50 text-muted-foreground',
                reservation.isBlacklisted &&
                    'bg-muted ring-2 ring-destructive/50',
            )}
        >
            <CardHeader className="flex flex-row items-start gap-3">
                {fields.has('rooms') && (
                    <RoomBox
                        box={reservation.roomBox}
                        href={reservationUrl(reservation)}
                    />
                )}
                <div className="flex min-w-0 flex-1 flex-col gap-1">
                    <div className="flex min-w-0 items-center gap-1.5">
                        <h2 className="truncate font-heading text-base leading-snug font-medium">
                            {onOpen ? (
                                <button
                                    type="button"
                                    onClick={onOpen}
                                    className="text-left after:absolute after:inset-0"
                                >
                                    {reservation.title}
                                </button>
                            ) : (
                                <Link
                                    href={reservationUrl(reservation)}
                                    className="after:absolute after:inset-0"
                                >
                                    {reservation.title}
                                </Link>
                            )}
                        </h2>
                        <ReservationMarkers reservation={reservation} />
                    </div>
                    <p className="truncate text-sm text-muted-foreground">
                        {reservationSubtitle(reservation)}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {reservation.propertyName && (
                            <>{reservation.propertyName} · </>
                        )}
                        Booked <DateText date={reservation.bookedOn} />
                    </p>
                </div>
                <DropdownMenu>
                    <DropdownMenuTrigger
                        render={
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                className="relative z-10"
                            />
                        }
                        aria-label={`Actions for ${reservation.reference}`}
                    >
                        <Ellipsis />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem
                            render={<Link href={reservationUrl(reservation)} />}
                        >
                            Open reservation
                        </DropdownMenuItem>
                        {reservation.bookerId !== null && (
                            <DropdownMenuItem
                                render={
                                    <Link
                                        href={bookerUrl(
                                            reservation,
                                            reservation.bookerId,
                                        )}
                                    />
                                }
                            >
                                Open guest
                            </DropdownMenuItem>
                        )}
                    </DropdownMenuContent>
                </DropdownMenu>
            </CardHeader>
            <CardContent className="flex flex-1 flex-col gap-2">
                <dl className="grid grid-cols-3 gap-2 rounded-lg bg-muted px-2.5 py-1.5 text-sm">
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Arrival
                        </dt>
                        <dd>
                            <DateText date={reservation.firstArrival} />
                        </dd>
                        {reservation.boatIn !== null && (
                            <BoatLine
                                label="Boat in"
                                value={reservation.boatIn}
                            />
                        )}
                    </div>
                    <div className="text-center">
                        <dt className="text-xs text-muted-foreground">Stay</dt>
                        <dd className="tabular-nums">
                            {reservation.stayLabel ??
                                `${reservation.nights} ${reservation.nights === 1 ? 'night' : 'nights'}`}
                        </dd>
                    </div>
                    <div className="text-right">
                        <dt className="text-xs text-muted-foreground">
                            Departure
                        </dt>
                        <dd>
                            <DateText date={reservation.lastDeparture} />
                        </dd>
                        {reservation.boatOut !== null && (
                            <BoatLine
                                label="Boat out"
                                value={reservation.boatOut}
                                end
                            />
                        )}
                    </div>
                </dl>
                {fields.has('company') && reservation.company !== null && (
                    <p className="flex min-w-0 items-center gap-1.5 text-sm">
                        <Building2
                            aria-label="Company"
                            className="size-4 shrink-0 text-muted-foreground"
                        />
                        <span className="truncate">{reservation.company}</span>
                    </p>
                )}
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <StatusBadge status={reservation.status} />
                    {fields.has('source') && (
                        <BookingSourceBadge
                            source={reservation.source}
                            size="sm"
                            className="relative z-10"
                        />
                    )}
                    {reservation.unitCount > 1 && (
                        <span className="tabular-nums">
                            {reservation.unitCount} units
                        </span>
                    )}
                    <span className="ml-auto flex items-center gap-3 tabular-nums">
                        <span
                            className="flex items-center gap-1"
                            aria-label={`${reservation.adults} adults`}
                        >
                            <User aria-hidden className="size-4" />
                            {reservation.adults}
                        </span>
                        <span
                            className="flex items-center gap-1"
                            aria-label={`${reservation.children} children`}
                        >
                            <Baby aria-hidden className="size-4" />
                            {reservation.children}
                        </span>
                    </span>
                </div>
                <div className="flex min-w-0 flex-col gap-1.5">
                    <p
                        className="flex min-w-0 items-center gap-1.5 text-sm"
                        title={reservation.roomTypes.join(', ')}
                    >
                        <BedDouble
                            aria-label="Room type"
                            className="size-4 shrink-0 text-muted-foreground"
                        />
                        <span className="truncate">
                            {reservation.roomTypes.join(', ')}
                        </span>
                    </p>
                    <ReservationPackageLine reservation={reservation} />
                    <ExternalReference reservation={reservation} />
                </div>
                {remarks
                    .filter((one) => one.text !== null && fields.has(one.key))
                    .map((one) => (
                        <p
                            key={one.key}
                            className="flex items-start gap-1.5 rounded-lg bg-muted px-2.5 py-1.5 text-sm"
                        >
                            <one.icon
                                aria-label={one.label}
                                className="mt-0.5 size-3.5 shrink-0 text-muted-foreground"
                            />
                            <span className="min-w-0 break-words">
                                {one.text}
                            </span>
                        </p>
                    ))}
                {showsDietary && (
                    <p className="flex items-start gap-1.5 rounded-lg bg-warning/10 px-2.5 py-1.5 text-sm text-warning-text">
                        <Utensils
                            aria-label="Dietary remarks"
                            className="mt-0.5 size-3.5 shrink-0"
                        />
                        <span className="min-w-0 break-words">
                            {reservation.dietary}
                        </span>
                    </p>
                )}
                {reservation.billedTo !== null ? (
                    <p className="mt-auto rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground">
                        Billed to {reservation.billedTo}
                    </p>
                ) : (
                    <dl
                        className={cn(
                            'mt-auto grid divide-x rounded-lg bg-muted py-2 text-sm',
                            showsBalance ? 'grid-cols-3' : 'grid-cols-2',
                        )}
                    >
                        <MoneyCell
                            label={<RoomTotalLabel />}
                            amount={reservation.total}
                        />
                        <MoneyCell
                            label="Paid"
                            amount={reservation.paid}
                            note={
                                Number(reservation.billedToCompany) > 0 ? (
                                    <>
                                        +{' '}
                                        <MoneyText
                                            amount={reservation.billedToCompany}
                                            currency={null}
                                            plain
                                        />{' '}
                                        billed to company
                                    </>
                                ) : undefined
                            }
                        />
                        {showsBalance && (
                            <MoneyCell
                                label="Balance"
                                amount={reservation.balance}
                                owing
                                note={
                                    reservation.depositHeld ? (
                                        <StatusBadge
                                            status={reservation.depositHeld}
                                            dot={false}
                                        />
                                    ) : undefined
                                }
                            />
                        )}
                    </dl>
                )}
            </CardContent>
        </Card>
    );
}

/**
 * One column of the money strip: a muted label above the amount. With `owing`, an amount above 0 shows in the danger
 * tone.
 */
function MoneyCell({
    label,
    amount,
    owing = false,
    note,
}: {
    label: ReactNode;
    amount: string;
    owing?: boolean;
    note?: ReactNode;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-0.5 px-3">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd
                className={cn(
                    'font-medium',
                    owing && Number(amount) > 0 && 'text-destructive',
                )}
            >
                <MoneyText amount={amount} currency={null} plain />
            </dd>
            {note && <dd className="text-xs text-muted-foreground">{note}</dd>}
        </div>
    );
}

/**
 * The boat line of the stay strip: a ship icon and the boat text. The icon sits next to the date edge, so Boat out reads
 * outward to the right. The direction is in the tooltip and the accessible name.
 */
function BoatLine({
    label,
    value,
    end = false,
}: {
    label: string;
    value: string;
    end?: boolean;
}) {
    return (
        <dd
            className={cn(
                'mt-0.5 flex items-center gap-1 text-xs text-muted-foreground',
                end && 'flex-row-reverse',
            )}
        >
            <Tooltip>
                <TooltipTrigger
                    render={
                        <span
                            role="img"
                            aria-label={label}
                            className="shrink-0"
                        />
                    }
                >
                    <Ship className="size-3.5" />
                </TooltipTrigger>
                <TooltipContent>{label}</TooltipContent>
            </Tooltip>
            <span className="truncate">{value}</span>
        </dd>
    );
}
