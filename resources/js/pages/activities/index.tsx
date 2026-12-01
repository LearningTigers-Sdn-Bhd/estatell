import { Head, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ListChecks, Tent } from 'lucide-react';
import { useState } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { EmptyState } from '@/components/pms/empty-state';
import { ActivityCrewCell as CrewCell } from '@/components/pms/facilities/activity-crew-cell';
import { ActivitySessionSheet } from '@/components/pms/facilities/activity-session-sheet';
import { TimelineBookFacility } from '@/components/pms/facilities/timeline-book-facility';
import type { TimelineBookingCell } from '@/components/pms/facilities/timeline-book-facility';
import { PageHeader } from '@/components/pms/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { assign, index } from '@/routes/activities';

type Slot = App.Data.Facilities.ActivitySlotData;
type Guide = App.Data.Facilities.FacilityGuideData;
type Boat = App.Data.Facilities.FacilityBoatData;
type Session = App.Data.Facilities.ActivitySessionData;

/** A `Y-m-d` date moved by whole days, in UTC so it never shifts. */
function shiftDay(date: string, days: number): string {
    const value = new Date(`${date}T00:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
}

const slotKey = (slot: Slot) =>
    `${slot.facilityId}|${slot.startsAt}|${slot.endsAt}`;

/** The `?session=` key of a slot: `{facility id}.{Y-m-d}.{H:i}-{H:i}`. */
const sessionKeyOf = (slot: Slot) =>
    `${slot.facilityId}.${slot.date}.${slot.startsAt}-${slot.endsAt}`;

/**
 * The Activity Calendar's Day view: every activity session of one date, by activity and start time, with the places
 * booked and the guide and boat of each. The Guide and Boat picks follow each activity's Needs a guide and Needs a boat;
 * a column hides when no session of the day needs it or has a pick. The list button opens the Session Sheet, kept in
 * the URL as `?session=`, whose bookings load as a partial reload. See docs/33-facilities/07-activities.md#day-view.
 */
export default function ActivitiesIndex({
    date,
    today,
    slots,
    canAssign,
    canViewList,
    canViewReservations,
    canViewEvents,
    canManageEvents,
    currency,
    guides,
    boats,
    sessionKey,
    session,
}: {
    date: string;
    today: string;
    slots: Slot[];
    canAssign: boolean;
    canViewList: boolean;
    canViewReservations: boolean;
    canViewEvents: boolean;
    canManageEvents: boolean;
    currency: App.Data.Property.CurrencyData | null;
    guides: Guide[];
    boats: Boat[];
    sessionKey: string | null;
    session: Session | null;
}) {
    const [openKey, setOpenKey] = useState<string | null>(sessionKey);
    const [loadingSession, setLoadingSession] = useState(false);
    const [bookingCell, setBookingCell] = useState<TimelineBookingCell | null>(
        null,
    );
    const canBook = canAssign && (canViewReservations || canViewEvents);

    const visit = (next: string) => {
        setOpenKey(null);
        router.get(
            index.url(undefined, { query: { date: next } }),
            {},
            { preserveScroll: true },
        );
    };
    const showSession = (key: string | null) => {
        setOpenKey(key);
        router.get(
            index.url(undefined, {
                query: key === null ? { date } : { date, session: key },
            }),
            {},
            {
                only: ['session', 'sessionKey'],
                preserveState: true,
                preserveScroll: true,
                replace: key === null,
                onStart: () => setLoadingSession(key !== null),
                onFinish: () => setLoadingSession(false),
            },
        );
    };
    const guideItems = guides.map((guide) => ({
        id: guide.id,
        label: guide.name,
        active: guide.active,
    }));
    const boatItems = boats.map((boat) => ({
        id: boat.id,
        label:
            boat.seats === null
                ? boat.name
                : `${boat.name} · ${boat.seats} seats`,
        active: boat.active,
    }));
    const showGuide = slots.some(
        (slot) => slot.needsGuide || slot.guideId !== null,
    );
    const showBoat = slots.some(
        (slot) => slot.needsBoat || slot.boatId !== null,
    );

    const save = (slot: Slot, guideId: number | null, boatId: number | null) =>
        router
            .optimistic<{ slots: Slot[]; session: Session | null }>((props) => {
                const picked = (item: Slot): Slot =>
                    slotKey(item) === slotKey(slot)
                        ? {
                              ...item,
                              guideId,
                              boatId,
                              boatSeats:
                                  boats.find((boat) => boat.id === boatId)
                                      ?.seats ?? null,
                          }
                        : item;

                return {
                    slots: props.slots.map(picked),
                    session: props.session && {
                        ...props.session,
                        slot: picked(props.session.slot),
                    },
                };
            })
            .put(
                assign.url({ facility: slot.facilityId }),
                {
                    date: slot.date,
                    starts_at: slot.startsAt,
                    ends_at: slot.endsAt,
                    facility_guide_id: guideId,
                    facility_boat_id: boatId,
                },
                { preserveScroll: true },
            );

    const people = slots.reduce((sum, slot) => sum + slot.booked, 0);
    const booked = slots.filter((slot) => slot.bookings > 0).length;

    return (
        <>
            <Head title="Activities" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Activities"
                    description={
                        slots.length === 0
                            ? 'Activity sessions of the day, with their guide and boat.'
                            : `${booked} of ${slots.length} ${slots.length === 1 ? 'session' : 'sessions'} booked · ${people} ${people === 1 ? 'person' : 'people'}`
                    }
                    actions={
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label="Previous day"
                                onClick={() => visit(shiftDay(date, -1))}
                            >
                                <ChevronLeft />
                            </Button>
                            <DatePicker
                                value={date}
                                onChange={(next) => next && visit(next)}
                                className="w-auto"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label="Next day"
                                onClick={() => visit(shiftDay(date, 1))}
                            >
                                <ChevronRight />
                            </Button>
                            {date !== today && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => visit(today)}
                                >
                                    Today
                                </Button>
                            )}
                        </div>
                    }
                />

                {slots.length === 0 ? (
                    <EmptyState
                        icon={Tent}
                        title="No activity sessions on this day."
                        description="Add sessions in Settings › Activities, or book one for a guest."
                    />
                ) : (
                    <div className="overflow-auto rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Time</TableHead>
                                    <TableHead>Activity</TableHead>
                                    <TableHead className="text-right">
                                        Booked
                                    </TableHead>
                                    {showGuide && <TableHead>Guide</TableHead>}
                                    {showBoat && <TableHead>Boat</TableHead>}
                                    <TableHead className="w-12">
                                        <span className="sr-only">
                                            Who is on it
                                        </span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {slots.map((slot) => {
                                    const full = slot.booked > slot.capacity;
                                    const overBoat =
                                        slot.boatSeats !== null &&
                                        slot.booked > slot.boatSeats;

                                    return (
                                        <TableRow key={slotKey(slot)}>
                                            <TableCell className="font-medium tabular-nums">
                                                {slot.startsAt}–{slot.endsAt}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    {slot.facility}
                                                    {!slot.isSession && (
                                                        <Badge variant="outline">
                                                            Other time
                                                        </Badge>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex flex-col items-end">
                                                    <span
                                                        className={
                                                            full
                                                                ? 'font-medium text-warning tabular-nums'
                                                                : 'tabular-nums'
                                                        }
                                                    >
                                                        {slot.booked} /{' '}
                                                        {slot.capacity}{' '}
                                                        {slot.unit}
                                                    </span>
                                                    {overBoat && (
                                                        <span className="text-xs text-warning">
                                                            Boat seats{' '}
                                                            {slot.boatSeats}
                                                        </span>
                                                    )}
                                                </div>
                                            </TableCell>
                                            {showGuide && (
                                                <TableCell>
                                                    <CrewCell
                                                        label={`Guide for ${slot.facility} ${slot.startsAt}`}
                                                        needed={slot.needsGuide}
                                                        canAssign={canAssign}
                                                        items={guideItems}
                                                        pickedId={slot.guideId}
                                                        className="w-44"
                                                        onPick={(guideId) =>
                                                            save(
                                                                slot,
                                                                guideId,
                                                                slot.boatId,
                                                            )
                                                        }
                                                    />
                                                </TableCell>
                                            )}
                                            {showBoat && (
                                                <TableCell>
                                                    <CrewCell
                                                        label={`Boat for ${slot.facility} ${slot.startsAt}`}
                                                        needed={slot.needsBoat}
                                                        canAssign={canAssign}
                                                        items={boatItems}
                                                        pickedId={slot.boatId}
                                                        className="w-48"
                                                        onPick={(boatId) =>
                                                            save(
                                                                slot,
                                                                slot.guideId,
                                                                boatId,
                                                            )
                                                        }
                                                    />
                                                </TableCell>
                                            )}
                                            <TableCell>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Who is on ${slot.facility} ${slot.startsAt}`}
                                                    onClick={() =>
                                                        showSession(
                                                            sessionKeyOf(slot),
                                                        )
                                                    }
                                                >
                                                    <ListChecks />
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </div>

            <ActivitySessionSheet
                open={openKey !== null && bookingCell === null}
                loading={loadingSession}
                session={session}
                guides={guideItems}
                boats={boatItems}
                canAssign={canAssign}
                canBook={canBook}
                canViewList={canViewList}
                onPick={save}
                onBook={(slot) =>
                    setBookingCell({
                        facilityId: slot.facilityId,
                        facilityName: slot.facility,
                        date: slot.date,
                        session: {
                            startsAt: slot.startsAt,
                            endsAt: slot.endsAt,
                        },
                    })
                }
                onClose={() => showSession(null)}
            />
            <TimelineBookFacility
                cell={bookingCell}
                onClose={() => setBookingCell(null)}
                canViewReservations={canViewReservations}
                canViewEvents={canViewEvents}
                canManageEvents={canManageEvents}
                currency={currency}
            />
        </>
    );
}

ActivitiesIndex.layout = {
    breadcrumbs: [{ title: 'Activities', href: index() }],
};
