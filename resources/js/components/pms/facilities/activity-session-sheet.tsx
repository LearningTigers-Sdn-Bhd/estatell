import { Link } from '@inertiajs/react';
import { ListChecks, Plus, Printer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ActivityCrewCell } from '@/components/pms/facilities/activity-crew-cell';
import { SessionBookingsTable } from '@/components/pms/facilities/session-bookings-table';
import { placesLine } from '@/components/pms/facilities/session-groups';
import type {
    CrewChange,
    CrewItem,
} from '@/components/pms/facilities/activity-crew-cell';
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
import { sessionPdf } from '@/routes/activities';
import { facilityBookings } from '@/routes/reports';

type Session = App.Data.Facilities.ActivitySessionData;
type Slot = App.Data.Facilities.ActivitySlotData;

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
    onPick: (slot: Slot, change: CrewChange) => void;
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
                                slot.boatmanId !== null ||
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
                                                        onPick(slot, {
                                                            guideId,
                                                        })
                                                    }
                                                />
                                            </dd>
                                        </>
                                    )}
                                    {(slot.needsBoat ||
                                        slot.boatmanId !== null) && (
                                        <>
                                            <dt className="text-muted-foreground">
                                                Boatman
                                            </dt>
                                            <dd>
                                                <ActivityCrewCell
                                                    label={`Boatman for ${slot.facility} ${slot.startsAt}`}
                                                    needed={slot.needsBoat}
                                                    canAssign={canAssign}
                                                    items={guides}
                                                    pickedId={slot.boatmanId}
                                                    className="w-full"
                                                    onPick={(boatmanId) =>
                                                        onPick(slot, {
                                                            boatmanId,
                                                        })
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
                                                        onPick(slot, {
                                                            boatId,
                                                        })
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

                            {shown?.needsVan && (
                                <p className="text-sm">
                                    <span className="text-muted-foreground">
                                        Van
                                    </span>{' '}
                                    {shown.van ??
                                        'Not set. Put it on a van on the Transfers page.'}
                                </p>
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
                                <SessionBookingsTable rows={shown.rows} />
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
