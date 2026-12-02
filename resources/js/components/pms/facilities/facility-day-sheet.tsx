import { Link, useHttp } from '@inertiajs/react';
import { ListChecks, Plus } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    placesLine,
    SessionBookingsTable,
} from '@/components/pms/facilities/session-bookings-table';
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
import { day as facilityDay } from '@/routes/front-desk/facilities';
import { facilityBookings } from '@/routes/reports';

type Facility = App.Data.Facilities.FacilityTimelineRowData;
type Session = App.Data.Facilities.FacilityDaySessionData;

/** The activity or facility and date whose day Sheet is open. */
export type FacilityDayCell = { facility: Facility; date: string };

type DayState =
    | { status: 'loading' }
    | { status: 'failed' }
    | { status: 'ready'; sessions: Session[] };

/** "Thu 3 Dec" for a `Y-m-d` date. */
function dayLabel(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

/** The heading of one table: "06:00–08:00 · 4 of 25 people booked, …", or the booking count of a facility. */
function sessionHeading(session: Session): string {
    if (session.startsAt === null || session.booked === null) {
        return `${session.rows.length} ${session.rows.length === 1 ? 'booking' : 'bookings'}, by start time.`;
    }

    return `${session.startsAt}–${session.endsAt} · ${placesLine({ booked: session.booked, capacity: session.capacity, unit: session.unit }, session)}`;
}

/**
 * The Timeline's day Sheet: who is booked on one activity or facility on one date. An activity shows one table for
 * each session of the day, a facility one table of the day by start time, with the Session Sheet's columns. The rows
 * load when the Sheet opens. Read only: the guide and boat stay on the Activity Calendar.
 * See docs/33-facilities/05-timeline-and-report.md#day-sheet.
 */
export function FacilityDaySheet({
    cell,
    canViewReports,
    onBook,
    onClose,
}: {
    cell: FacilityDayCell | null;
    canViewReports: boolean;
    /** Closes the Sheet and opens the Book flow. Left out without `facilities.book`. */
    onBook?: (facility: Facility, date: string) => void;
    onClose: () => void;
}) {
    // The last cell stays on screen while the Sheet slides out.
    const [kept, setKept] = useState<FacilityDayCell | null>(cell);

    if (cell !== null && cell !== kept) {
        setKept(cell);
    }

    const shown = cell ?? kept;

    return (
        <Sheet open={cell !== null} onOpenChange={(open) => !open && onClose()}>
            <SheetContent className="data-[side=right]:sm:max-w-3xl">
                {shown && (
                    <>
                        <SheetHeader>
                            <SheetTitle>
                                {shown.facility.name} · {dayLabel(shown.date)}
                            </SheetTitle>
                            <SheetDescription>
                                {shown.facility.kind === 'activity'
                                    ? 'Who is booked on each session of the day.'
                                    : 'Who is booked on this day.'}
                            </SheetDescription>
                        </SheetHeader>
                        <div className="flex flex-1 flex-col gap-6 overflow-y-auto px-4">
                            <DaySessions
                                key={`${shown.facility.id}|${shown.date}`}
                                facilityId={shown.facility.id}
                                date={shown.date}
                            />
                        </div>
                        <SheetFooter className="flex-row flex-wrap justify-between gap-2 border-t bg-muted/50">
                            {onBook ? (
                                <Button
                                    type="button"
                                    onClick={() =>
                                        onBook(shown.facility, shown.date)
                                    }
                                >
                                    <Plus data-icon="inline-start" />
                                    New booking
                                </Button>
                            ) : (
                                <span />
                            )}
                            {canViewReports && (
                                <Link
                                    href={facilityBookings.url(undefined, {
                                        query: {
                                            tab:
                                                shown.facility.kind ===
                                                'activity'
                                                    ? 'activities'
                                                    : 'facilities',
                                            from: shown.date,
                                            to: shown.date,
                                            facilities: String(
                                                shown.facility.id,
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
                            )}
                        </SheetFooter>
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}

function DaySessions({
    facilityId,
    date,
}: {
    facilityId: number;
    date: string;
}) {
    const url = facilityDay.url({ facility: facilityId, date });
    const http = useHttp<Record<string, never>, Session[]>('get', url, {});
    const [state, setState] = useState<DayState>({ status: 'loading' });
    const [attempt, setAttempt] = useState(0);
    // The skeleton shows only when loading takes longer than a blink, so a fast answer never flashes it.
    const [slow, setSlow] = useState(false);

    useEffect(() => {
        let current = true;
        const timer = window.setTimeout(() => current && setSlow(true), 200);

        setState({ status: 'loading' });
        http.submit()
            .then(
                (sessions) =>
                    current && setState({ status: 'ready', sessions }),
            )
            .catch(() => current && setState({ status: 'failed' }));

        return () => {
            current = false;
            window.clearTimeout(timer);
        };
        // The request depends only on the url and the attempt.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [url, attempt]);

    if (state.status === 'loading') {
        return (
            slow && (
                <div className="flex flex-col gap-2" aria-busy="true">
                    <Skeleton className="h-6 w-2/3" />
                    <Skeleton className="h-14 w-full" />
                    <Skeleton className="h-14 w-full" />
                </div>
            )
        );
    }

    if (state.status === 'failed') {
        return (
            <div className="flex items-center justify-between gap-2 text-sm text-muted-foreground">
                Could not load the bookings.
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setAttempt((count) => count + 1)}
                >
                    Try again
                </Button>
            </div>
        );
    }

    if (state.sessions.length === 0) {
        return (
            <p className="py-6 text-center text-sm text-muted-foreground">
                No sessions on this day.
            </p>
        );
    }

    return state.sessions.map((session) => (
        <section
            key={session.startsAt ?? 'day'}
            className="flex flex-col gap-2"
        >
            <h3
                className={
                    session.booked !== null && session.booked > session.capacity
                        ? 'text-sm font-medium text-warning tabular-nums'
                        : 'text-sm font-medium tabular-nums'
                }
            >
                {sessionHeading(session)}
            </h3>
            {session.rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No one has booked this session yet.
                </p>
            ) : (
                <SessionBookingsTable rows={session.rows} />
            )}
        </section>
    ));
}
