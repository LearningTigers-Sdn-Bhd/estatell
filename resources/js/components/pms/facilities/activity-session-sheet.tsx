import { Link, usePage } from '@inertiajs/react';
import { Baby, ListChecks, Plus, Printer, UserRound } from 'lucide-react';
import { useRef } from 'react';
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
import { facilityBookings, pdf } from '@/routes/reports';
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

/** "4 of 25 people booked, 3 from rooms and 1 non-room." as a plain sentence, with no middle dots. */
function placesLine(session: Session): string {
    const { slot, fromRooms, nonRoom } = session;

    if (slot.booked === 0) {
        return `No one booked yet. ${slot.capacity} places open.`;
    }

    const booked = `${slot.booked} of ${slot.capacity} ${slot.unit} booked`;

    if (slot.booked > slot.capacity) {
        return `${booked}, ${slot.booked - slot.capacity} over.`;
    }

    if (nonRoom === 0) {
        return `${booked}, all from rooms.`;
    }

    if (fromRooms === 0) {
        return `${booked}, all non-room.`;
    }

    return `${booked}, ${fromRooms} from rooms and ${nonRoom} non-room.`;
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
    // The party line joins people with " · ": one person a line here.
    const party = row.party ? row.party.split(' · ') : [];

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
                <div className="flex flex-col gap-1">
                    {party.map((person) => (
                        <span key={person}>{person}</span>
                    ))}
                </div>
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
            <TableCell className="max-w-64 min-w-48 whitespace-normal">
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
    /** True while the session's bookings load: shows the skeleton even over an older session. */
    loading: boolean;
    /** Null while it loads, or when the session is gone. */
    session: Session | null;
    guides: CrewItem[];
    boats: CrewItem[];
    canAssign: boolean;
    canBook: boolean;
    canViewList: boolean;
    onPick: (slot: Slot, guideId: number | null, boatId: number | null) => void;
    onBook: (slot: Slot) => void;
    onClose: () => void;
}) {
    const { csrfToken } = usePage().props;
    const printRef = useRef<HTMLFormElement>(null);
    const slot = session?.slot ?? null;

    return (
        <Sheet open={open} onOpenChange={(next) => !next && onClose()}>
            <SheetContent className="data-[side=right]:sm:max-w-3xl">
                {!loading && (slot === null || session === null) ? (
                    <SheetHeader>
                        <SheetTitle>Session not found</SheetTitle>
                        <SheetDescription>
                            This session is no longer on the calendar. Close
                            this and pick another.
                        </SheetDescription>
                    </SheetHeader>
                ) : loading || slot === null || session === null ? (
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
                                {slot.facility} · {dayLabel(slot.date)} ·{' '}
                                {slot.startsAt}–{slot.endsAt}
                            </SheetTitle>
                            <SheetDescription
                                className={
                                    slot.booked > slot.capacity
                                        ? 'font-medium text-warning tabular-nums'
                                        : 'tabular-nums'
                                }
                            >
                                {placesLine(session)}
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

                            {session.rows.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    No one has booked this session yet.
                                </p>
                            ) : (
                                <div className="rounded-lg border">
                                    <Table className="min-w-max">
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Booking</TableHead>
                                                <TableHead>Type</TableHead>
                                                <TableHead>Party</TableHead>
                                                <TableHead>Pax</TableHead>
                                                <TableHead>Phone</TableHead>
                                                <TableHead>Stay</TableHead>
                                                <TableHead>Remarks</TableHead>
                                                <TableHead>Status</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {session.rows.map((row) => (
                                                <BookingRow
                                                    key={row.id}
                                                    row={row}
                                                />
                                            ))}
                                        </TableBody>
                                        <TableFooter>
                                            <TableRow>
                                                <TableCell
                                                    colSpan={3}
                                                    className="font-medium"
                                                >
                                                    Total
                                                </TableCell>
                                                <TableCell colSpan={5}>
                                                    <Pax
                                                        adults={session.rows.reduce(
                                                            (sum, row) =>
                                                                sum +
                                                                row.adults,
                                                            0,
                                                        )}
                                                        children={session.rows.reduce(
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

                        <SheetFooter className="flex-row flex-wrap justify-between gap-2">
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
                                    {session.rows.length > 0 && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                printRef.current?.submit()
                                            }
                                        >
                                            <Printer data-icon="inline-start" />
                                            Print
                                        </Button>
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

                        {canViewList && (
                            <form
                                ref={printRef}
                                method="post"
                                action={pdf.url({
                                    report: 'facility-bookings',
                                })}
                                target="_blank"
                                hidden
                            >
                                <input
                                    type="hidden"
                                    name="_token"
                                    value={csrfToken}
                                />
                                <input
                                    type="hidden"
                                    name="from"
                                    value={slot.date}
                                />
                                <input
                                    type="hidden"
                                    name="to"
                                    value={slot.date}
                                />
                                <input type="hidden" name="sort" value="date" />
                                {session.rows.map((row) => (
                                    <input
                                        key={row.id}
                                        type="hidden"
                                        name="rowKeys[]"
                                        value={String(row.id)}
                                    />
                                ))}
                            </form>
                        )}
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
