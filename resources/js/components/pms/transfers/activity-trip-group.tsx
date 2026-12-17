import { Link } from '@inertiajs/react';
import { Bus, Clock, Ellipsis, Mountain, TriangleAlert, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { show as eventShow } from '@/routes/events';
import { show as reservationShow } from '@/routes/reservations';

type Trip = App.Data.Transfers.ActivityTripData;
type Booking = App.Data.Facilities.ActivityVanBookingData;

/** One activity trip of the List tab, with what its van run adds: the labels, seats and clashes. */
export type ActivityTripGroupData = {
    kind: 'activity';
    key: string;
    trip: Trip;
    vehicleLabel: string | null;
    driverName: string | null;
    guideLabel: string | null;
    outsourcedBy: string | null;
    seats: number | null;
    overSeats: boolean;
    clashes: boolean;
    jobClash: boolean;
};

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <span>
            <span className="text-muted-foreground">{label}</span> {children}
        </span>
    );
}

function bookingUrl(booking: Booking): string | null {
    if (booking.reservationId !== null) {
        return reservationShow.url({ reservation: booking.reservationId });
    }

    return booking.eventId === null
        ? null
        : eventShow.url({ event: booking.eventId });
}

function pax(booking: Booking): string {
    return booking.children > 0
        ? `${booking.adults}A ${booking.children}C`
        : `${booking.adults}A`;
}

/**
 * An activity trip on the Transfers List tab: the van's time to the session end and the activity in focus, the van,
 * driver and guide (or "No van yet" in the warning tone), the pax against the van's seats and a ⋯ menu, then one row
 * per booking. Its van is picked here (`transfers.activity-trip`), not by ticking rows. See
 * docs/24-transportation/12-activity-trips.md.
 */
export function ActivityTripGroup({
    group,
    canManage,
    onPutOnVan,
    onRemove,
}: {
    group: ActivityTripGroupData;
    canManage: boolean;
    onPutOnVan: () => void;
    onRemove: () => void;
}) {
    const { trip } = group;
    const onVan = trip.runId !== null;
    const title = `${trip.activity} ${trip.leavesAt}`;

    return (
        <section className="flex flex-col overflow-hidden rounded-lg border">
            <div className="flex items-start gap-3 bg-muted/50 px-3 py-1.5">
                <span className="flex h-5 w-4 shrink-0 items-center">
                    <Mountain aria-hidden className="size-4" />
                </span>
                <div className="flex min-w-0 flex-1 flex-col">
                    <div className="flex flex-wrap items-baseline gap-x-3">
                        <h2 className="flex flex-wrap items-baseline gap-x-3 text-sm">
                            <span className="font-semibold tabular-nums">
                                {trip.leavesAt} → {trip.endsAt}
                            </span>
                            <span className="font-medium">{trip.activity}</span>
                        </h2>
                        <span className="text-sm text-muted-foreground">
                            Activity
                            {trip.leavesAt !== trip.startsAt &&
                                ` · starts ${trip.startsAt}`}
                        </span>
                    </div>
                    <p className="flex flex-wrap items-center gap-x-4 text-sm">
                        {onVan ? (
                            <>
                                {group.outsourcedBy && (
                                    <Fact label="Outsourced">
                                        {group.outsourcedBy}
                                    </Fact>
                                )}
                                {group.vehicleLabel !== null && (
                                    <Fact label="Van">
                                        {group.vehicleLabel}
                                    </Fact>
                                )}
                                <Fact label="Driver">
                                    {group.driverName ?? 'Not set'}
                                </Fact>
                                {group.guideLabel && (
                                    <Fact label="Guide">
                                        {group.guideLabel}
                                    </Fact>
                                )}
                            </>
                        ) : (
                            <span className="inline-flex items-center gap-1 font-medium text-warning">
                                <TriangleAlert
                                    aria-hidden
                                    className="size-3.5"
                                />
                                No van yet
                            </span>
                        )}
                        {trip.activityGuide && (
                            <Fact label="Activity guide">
                                {trip.activityGuide}
                            </Fact>
                        )}
                        {group.clashes && (
                            <span className="inline-flex items-center gap-1 text-warning">
                                <TriangleAlert
                                    aria-hidden
                                    className="size-3.5"
                                />
                                Overlaps another run of this van
                            </span>
                        )}
                        {group.jobClash && (
                            <span className="inline-flex items-center gap-1 text-warning">
                                <TriangleAlert
                                    aria-hidden
                                    className="size-3.5"
                                />
                                The van has a job during this trip
                            </span>
                        )}
                    </p>
                </div>
                <span className="flex shrink-0 items-center gap-1">
                    <StatusBadge
                        status={{
                            value: group.overSeats ? 'over' : 'seats',
                            label:
                                group.seats === null
                                    ? `${trip.pax} pax`
                                    : `${trip.pax} / ${group.seats} seats`,
                            tone: group.overSeats ? 'warning' : 'neutral',
                        }}
                        dot={false}
                    />
                    {canManage &&
                        (onVan ? (
                            <DropdownMenu>
                                <DropdownMenuTrigger
                                    render={
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            aria-label={`Actions for ${title}`}
                                        />
                                    }
                                >
                                    <Ellipsis />
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    className="w-auto min-w-48"
                                >
                                    <DropdownMenuItem onClick={onPutOnVan}>
                                        <Bus />
                                        Change van and driver
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onClick={onPutOnVan}>
                                        <Clock />
                                        Change time
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem
                                        variant="destructive"
                                        onClick={onRemove}
                                    >
                                        <X />
                                        Remove from van
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        ) : (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={onPutOnVan}
                            >
                                <Bus data-icon="inline-start" />
                                Put on a van
                            </Button>
                        ))}
                </span>
            </div>

            <div className="hidden md:block">
                <Table className="xl:table-fixed">
                    <TableHeader>
                        <TableRow className="[&>th]:h-8 [&>th]:text-xs [&>th]:text-muted-foreground">
                            <TableHead className="w-44">Guest</TableHead>
                            <TableHead className="w-36">Booking</TableHead>
                            <TableHead className="w-28">Room</TableHead>
                            <TableHead className="w-24">Pax</TableHead>
                            <TableHead className="w-36">Phone</TableHead>
                            <TableHead>Note</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {trip.bookings.map((booking) => (
                            <TableRow key={booking.id}>
                                <TableCell className="truncate">
                                    {booking.owner ?? '—'}
                                </TableCell>
                                <TableCell>
                                    <BookingLink booking={booking} />
                                </TableCell>
                                <TableCell className="truncate">
                                    {booking.rooms ??
                                        (booking.eventId === null
                                            ? '—'
                                            : 'Non-room')}
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    {pax(booking)}
                                </TableCell>
                                <TableCell className="truncate tabular-nums">
                                    {booking.phone ?? '—'}
                                </TableCell>
                                <TableCell className="truncate text-muted-foreground">
                                    {booking.notes ?? ''}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>

            <ul className="flex flex-col divide-y md:hidden">
                {trip.bookings.map((booking) => (
                    <li
                        key={booking.id}
                        className="flex flex-col gap-0.5 px-3 py-2 text-sm"
                    >
                        <span className="font-medium">
                            {booking.owner ?? booking.reference}
                        </span>
                        <span className="text-muted-foreground">
                            <BookingLink booking={booking} /> ·{' '}
                            {booking.rooms ?? 'Non-room'} · {pax(booking)}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function BookingLink({ booking }: { booking: Booking }) {
    const url = bookingUrl(booking);

    return url === null ? (
        <span>{booking.reference}</span>
    ) : (
        <Link href={url} className="underline-offset-4 hover:underline">
            {booking.reference}
        </Link>
    );
}
