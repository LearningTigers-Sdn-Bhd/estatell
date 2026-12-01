import { Link } from '@inertiajs/react';
import { Baby, ListChecks, Plus, Printer, UserRound } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ActivityCrewCell } from '@/components/pms/facilities/activity-crew-cell';
import type { CrewItem } from '@/components/pms/facilities/activity-crew-cell';
import { StatusBadge } from '@/components/pms/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { show as eventShow } from '@/routes/events';
import { sessionPdf } from '@/routes/activities';
import { facilityBookings } from '@/routes/reports';
import { show as reservationShow } from '@/routes/reservations';

type Session = App.Data.Facilities.ActivitySessionData;
type Slot = App.Data.Facilities.ActivitySlotData;
type Row = App.Data.Facilities.ActivitySessionRowData;

/** "Thu 15 Oct" for a `Y-m-d` date. */
function dayLabel(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

/**
 * "4 of 25 people booked, 3 from rooms and 1 non-room." as a plain sentence, with no middle dots. Without the split
 * (while the bookings load) it stops after the places: "4 of 25 people booked."
 */
function placesLine(
    slot: Slot,
    split: { fromRooms: number; nonRoom: number } | null,
): string {
    if (slot.booked === 0) {
        return `No one booked yet. ${slot.capacity} places open.`;
    }

    const booked = `${slot.booked} of ${slot.capacity} ${slot.unit} booked`;

    if (slot.booked > slot.capacity) {
        return `${booked}, ${slot.booked - slot.capacity} over.`;
    }

    if (split === null) {
        return `${booked}.`;
    }

    if (split.nonRoom === 0) {
        return `${booked}, all from rooms.`;
    }

    if (split.fromRooms === 0) {
        return `${booked}, all non-room.`;
    }

    return `${booked}, ${split.fromRooms} from rooms and ${split.nonRoom} non-room.`;
}

/** "29 Nov – 3 Dec", or "1 – 2 Dec" inside one month, for `Y-m-d` dates. */
function stayLabel(from: string, to: string): string {
    const format = (date: string, options: Intl.DateTimeFormatOptions) =>
        new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
            ...options,
            timeZone: 'UTC',
        });
    const end = format(to, { day: 'numeric', month: 'short' });

    if (from === to) {
        return end;
    }

    return from.slice(0, 7) === to.slice(0, 7)
        ? `${format(from, { day: 'numeric' })} – ${end}`
        : `${format(from, { day: 'numeric', month: 'short' })} – ${end}`;
}

/** Adults and children as icons with counts: the Pax cell and the total row. */
function Pax({ adults, children }: { adults: number; children: number }) {
    return (
        <span
            className="inline-flex items-center gap-3 tabular-nums"
            aria-label={`${adults} adults, ${children} children`}
        >
            <span className="inline-flex items-center gap-1">
                <UserRound className="size-4 text-muted-foreground" />
                {adults}
            </span>
            <span className="inline-flex items-center gap-1">
                <Baby className="size-4 text-muted-foreground" />
                {children}
            </span>
        </span>
    );
}

function BookingRow({ row }: { row: Row }) {
    const href =
        row.reservationId !== null
            ? reservationShow.url({ reservation: row.reservationId })
            : row.eventId !== null
              ? eventShow.url({ event: row.eventId })
              : null;
    const isEvent = row.eventId !== null;

    return (
        <TableRow className="align-top">
            <TableCell>
                <div className="flex flex-col items-start gap-1">
                    {href ? (
                        <Link
                            href={href}
                            className="font-medium hover:underline"
                        >
                            {row.owner}
                        </Link>
                    ) : (
                        <span className="font-medium">{row.owner}</span>
                    )}
                    <span className="text-muted-foreground">
                        {row.bookingNumber}
                    </span>
                    {row.private && <Badge variant="outline">Private</Badge>}
                </div>
            </TableCell>
            <TableCell>
                {isEvent ? (
                    <Badge variant="outline">Non-room</Badge>
                ) : row.rooms === null ? (
                    <span className="text-muted-foreground">No room yet</span>
                ) : (
                    `${row.rooms.includes(',') ? 'Rooms' : 'Room'} ${row.rooms}`
                )}
            </TableCell>
            <TableCell>
                <Pax adults={row.adults} children={row.children} />
            </TableCell>
            <TableCell className="tabular-nums">{row.phone ?? '—'}</TableCell>
            <TableCell>
                <div className="flex flex-col gap-1">
                    <span className="tabular-nums">
                        {row.stayFrom && row.stayTo
                            ? stayLabel(row.stayFrom, row.stayTo)
                            : '—'}
                    </span>
                    {row.inHouse && (
                        <span className="text-muted-foreground">In house</span>
                    )}
                </div>
            </TableCell>
            <TableCell className="max-w-64 whitespace-normal">
                <div className="flex flex-col gap-1">
                    {row.notes && <span>{row.notes}</span>}
                    {row.eventNotes && <span>Event: {row.eventNotes}</span>}
                    {row.dietary && (
                        <span className="text-warning">
                            Dietary: {row.dietary}
                        </span>
                    )}
                    {row.package && <span>Package: {row.package}</span>}
                </div>
            </TableCell>
            <TableCell>
                <StatusBadge status={row.status} />
            </TableCell>
        </TableRow>
    );
}

/**
 * The Session Sheet of the Activity Calendar: who is on one activity session, the places from room reservations and
 * from events, and its guide and boat. Opened by the Day view's list button (and the week cards). Print is the
 * Facility bookings PDF of this session's bookings only; Open full report is the report for the activity and date.
 * See docs/33-facilities/07-activities.md#session-sheet.
 */
export function ActivitySessionSheet({
    open,
    loading,
    session,
    pickedSlot,
    guides,
    boats,
    canAssign,
    canBook,
    canViewList,
    onPick,
    onBook,
    onClose,
}: {
    open: boolean;
    /** True while the session's bookings load: the rows wait (with a skeleton after 200 ms), never an older session's. */
    loading: boolean;
    /** Null while it loads, or when the session is gone. */
    session: Session | null;
    /**
     * The calendar's slot that was clicked: the header, the sentence and the crew pickers show from it at once, so only
     * the bookings wait for the server. Null on a shared link, until the session loads.
     */
    pickedSlot: Slot | null;
    guides: CrewItem[];
    boats: CrewItem[];
    canAssign: boolean;
    canBook: boolean;
    canViewList: boolean;
    onPick: (slot: Slot, guideId: number | null, boatId: number | null) => void;
    onBook: (slot: Slot) => void;
    onClose: () => void;
}) {
    // The last session shown stays on screen while the Sheet slides out: closing reloads `session` as null, which
    // would otherwise turn the closing Sheet into "Session not found".
    const [kept, setKept] = useState<Session | null>(session);

    if (session !== null && session !== kept) {
        setKept(session);
    }

    const shown = loading ? null : (session ?? (open ? null : kept));
    const slot = loading ? pickedSlot : (shown?.slot ?? null);
    // The skeleton shows only when loading takes longer than a blink, so a fast answer never flashes it.
    const [slow, setSlow] = useState(false);

    useEffect(() => {
        if (!loading) {
            return;
        }

        const timer = window.setTimeout(() => setSlow(true), 200);

        return () => {
            window.clearTimeout(timer);
            setSlow(false);
        };
    }, [loading]);

    return (
        <Sheet open={open} onOpenChange={(next) => !next && onClose()}>
            <SheetContent className="data-[side=right]:sm:max-w-3xl">
                {!loading && shown === null ? (
                    <SheetHeader>
                        <SheetTitle>Session not found</SheetTitle>
                        <SheetDescription>
                            This session is no longer on the calendar. Close
                            this and pick another.
                        </SheetDescription>
                    </SheetHeader>
                ) : slot === null ? (
                    <SheetHeader>
                        <SheetTitle>Session</SheetTitle>
                        <SheetDescription>
                            Loading who is going…
                        </SheetDescription>
                        <div
                            className="flex flex-col gap-2 pt-2"
                            aria-busy="true"
                        >
                            <Skeleton className="h-6 w-2/3" />
                            <Skeleton className="h-14 w-full" />
                            <Skeleton className="h-14 w-full" />
                        </div>
                    </SheetHeader>
                ) : (
                    <>
                        <SheetHeader>
                            <SheetTitle>
                                {slot.facility}, {dayLabel(slot.date)},{' '}
                                {slot.startsAt}–{slot.endsAt}
                            </SheetTitle>
                            <SheetDescription
                                className={
                                    slot.booked > slot.capacity
                                        ? 'font-medium text-warning tabular-nums'
                                        : 'tabular-nums'
                                }
                            >
                                {placesLine(slot, shown)}
                            </SheetDescription>
                        </SheetHeader>

                        <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4">
                            {(slot.needsGuide ||
                                slot.guideId !== null ||
                                slot.needsBoat ||
                                slot.boatId !== null) && (
                                <dl className="grid grid-cols-[auto_1fr] items-center gap-x-4 gap-y-2 text-sm">
                                    {(slot.needsGuide ||
                                        slot.guideId !== null) && (
                                        <>
                                            <dt className="text-muted-foreground">
                                                Guide
                                            </dt>
                                            <dd>
                                                <ActivityCrewCell
                                                    label={`Guide for ${slot.facility} ${slot.startsAt}`}
                                                    needed={slot.needsGuide}
                                                    canAssign={canAssign}
                                                    items={guides}
                                                    pickedId={slot.guideId}
                                                    className="w-full"
                                                    onPick={(guideId) =>
                                                        onPick(
                                                            slot,
                                                            guideId,
                                                            slot.boatId,
                                                        )
                                                    }
                                                />
                                            </dd>
                                        </>
                                    )}
                                    {(slot.needsBoat ||
                                        slot.boatId !== null) && (
                                        <>
                                            <dt className="text-muted-foreground">
                                                Boat
                                            </dt>
                                            <dd className="flex flex-col gap-1">
                                                <ActivityCrewCell
                                                    label={`Boat for ${slot.facility} ${slot.startsAt}`}
                                                    needed={slot.needsBoat}
                                                    canAssign={canAssign}
                                                    items={boats}
                                                    pickedId={slot.boatId}
                                                    className="w-full"
                                                    onPick={(boatId) =>
                                                        onPick(
                                                            slot,
                                                            slot.guideId,
                                                            boatId,
                                                        )
                                                    }
                                                />
                                                {slot.boatSeats !== null &&
                                                    slot.booked >
                                                        slot.boatSeats && (
                                                        <span className="text-xs text-warning">
                                                            Boat seats{' '}
                                                            {slot.boatSeats}
                                                        </span>
                                                    )}
                                            </dd>
                                        </>
                                    )}
                                </dl>
                            )}

                            {shown === null ? (
                                slow && (
                                    <div
                                        className="flex flex-col gap-2"
                                        aria-busy="true"
                                    >
                                        <Skeleton className="h-10 w-full" />
                                        <Skeleton className="h-14 w-full" />
                                        <Skeleton className="h-14 w-full" />
                                    </div>
                                )
                            ) : shown.rows.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    No one has booked this session yet.
                                </p>
                            ) : (
                                <div className="rounded-lg border">
                                    {/* Each column keeps a minimum width; the table scrolls sideways instead of squeezing. */}
                                    <Table className="min-w-max">
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead className="min-w-40">
                                                    Booking
                                                </TableHead>
                                                <TableHead className="min-w-28">
                                                    Type
                                                </TableHead>
                                                <TableHead className="min-w-24">
                                                    Pax
                                                </TableHead>
                                                <TableHead className="min-w-36">
                                                    Phone
                                                </TableHead>
                                                <TableHead className="min-w-32">
                                                    Stay
                                                </TableHead>
                                                <TableHead className="min-w-48">
                                                    Remarks
                                                </TableHead>
                                                <TableHead className="min-w-28">
                                                    Status
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {shown.rows.map((row) => (
                                                <BookingRow
                                                    key={row.id}
                                                    row={row}
                                                />
                                            ))}
                                        </TableBody>
                                        <TableFooter>
                                            <TableRow>
                                                <TableCell
                                                    colSpan={2}
                                                    className="font-medium"
                                                >
                                                    Total
                                                </TableCell>
                                                <TableCell colSpan={5}>
                                                    <Pax
                                                        adults={shown.rows.reduce(
                                                            (sum, row) =>
                                                                sum +
                                                                row.adults,
                                                            0,
                                                        )}
                                                        children={shown.rows.reduce(
                                                            (sum, row) =>
                                                                sum +
                                                                row.children,
                                                            0,
                                                        )}
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        </TableFooter>
                                    </Table>
                                </div>
                            )}
                        </div>

                        <SheetFooter className="flex-row flex-wrap justify-between gap-2 border-t bg-muted/50">
                            {canBook ? (
                                <Button
                                    type="button"
                                    onClick={() => onBook(slot)}
                                >
                                    <Plus data-icon="inline-start" />
                                    Book
                                </Button>
                            ) : (
                                <span />
                            )}
                            {canViewList && (
                                <div className="flex gap-2">
                                    {(shown?.rows.length ?? 0) > 0 && (
                                        <a
                                            href={sessionPdf.url(undefined, {
                                                query: {
                                                    session: `${slot.facilityId}.${slot.date}.${slot.startsAt}-${slot.endsAt}`,
                                                },
                                            })}
                                            target="_blank"
                                            rel="noreferrer"
                                            className={buttonVariants({
                                                variant: 'outline',
                                            })}
                                        >
                                            <Printer data-icon="inline-start" />
                                            Print
                                        </a>
                                    )}
                                    <Link
                                        href={facilityBookings.url(undefined, {
                                            query: {
                                                tab: 'activities',
                                                from: slot.date,
                                                to: slot.date,
                                                facilities: String(
                                                    slot.facilityId,
                                                ),
                                            },
                                        })}
                                        className={buttonVariants({
                                            variant: 'outline',
                                        })}
                                    >
                                        <ListChecks data-icon="inline-start" />
                                        Open full report
                                    </Link>
                                </div>
                            )}
                        </SheetFooter>
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
