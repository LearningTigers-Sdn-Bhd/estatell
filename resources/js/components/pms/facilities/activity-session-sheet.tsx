import { Link, usePage } from '@inertiajs/react';
import { ListChecks, Plus, Printer } from 'lucide-react';
import { useRef } from 'react';
import { ActivityCrewCell } from '@/components/pms/facilities/activity-crew-cell';
import type { CrewItem } from '@/components/pms/facilities/activity-crew-cell';
import { StatusBadge } from '@/components/pms/status-badge';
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

/** "11 / 12 people · 8 from rooms · 3 non-room", leaving out a part that is 0. */
function placesLine(session: Session): string {
    const { slot } = session;

    return [
        `${slot.booked} / ${slot.capacity} ${slot.unit}`,
        session.fromRooms > 0 ? `${session.fromRooms} from rooms` : null,
        session.nonRoom > 0 ? `${session.nonRoom} non-room` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

function BookingRow({ row }: { row: Row }) {
    const href =
        row.reservationId !== null
            ? reservationShow.url({ reservation: row.reservationId })
            : row.eventId !== null
              ? eventShow.url({ event: row.eventId })
              : null;
    const remarks = [
        row.dietary ? `Dietary: ${row.dietary}` : null,
        row.package ? `Package: ${row.package}` : null,
    ].filter(Boolean);

    return (
        <li className="flex flex-col gap-1 py-3">
            <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 flex-col">
                    {href ? (
                        <Link
                            href={href}
                            className="truncate font-medium hover:underline"
                        >
                            {row.owner}
                        </Link>
                    ) : (
                        <span className="truncate font-medium">
                            {row.owner}
                        </span>
                    )}
                    <span className="text-sm text-muted-foreground">
                        {row.ref}
                        {row.phone && ` · ${row.phone}`}
                    </span>
                </div>
                <div className="flex shrink-0 items-center gap-2">
                    <span className="tabular-nums">{row.quantity}</span>
                    <StatusBadge status={row.status} />
                </div>
            </div>
            {row.party && (
                <p className="text-sm text-muted-foreground">{row.party}</p>
            )}
            {row.notes && <p className="text-sm">{row.notes}</p>}
            {remarks.length > 0 && (
                <p className="text-sm text-warning">{remarks.join(' · ')}</p>
            )}
        </li>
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
            <SheetContent className="data-[side=right]:sm:max-w-lg">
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
                                <ul className="flex flex-col divide-y">
                                    {session.rows.map((row) => (
                                        <BookingRow key={row.id} row={row} />
                                    ))}
                                </ul>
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
