import type { CrewChange } from '@/components/pms/facilities/activity-crew-cell';
import { Head, router } from '@inertiajs/react';
import {
    CalendarDays,
    CalendarRange,
    ChevronLeft,
    ChevronRight,
    Plus,
    Tent,
} from 'lucide-react';
import { useState } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { EmptyState } from '@/components/pms/empty-state';
import { knownHidden } from '@/components/pms/facility-filter';
import { FacilityFilterField } from '@/components/pms/facility-filter-field';
import { ActivityDayTable } from '@/components/pms/facilities/activity-day-table';
import { useHiddenActivities } from '@/components/pms/facilities/activity-filter';
import { ActivitySessionSheet } from '@/components/pms/facilities/activity-session-sheet';
import {
    bookedSlots,
    sessionSummary,
    shiftDay,
} from '@/components/pms/facilities/activity-week';
import { ActivityWeekGrid } from '@/components/pms/facilities/activity-week-grid';
import { TimelineBookFacility } from '@/components/pms/facilities/timeline-book-facility';
import type { TimelineBookingCell } from '@/components/pms/facilities/timeline-book-facility';
import { PageHeader } from '@/components/pms/page-header';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { assign, index } from '@/routes/activities';

type Slot = App.Data.Facilities.ActivitySlotData;
type Guide = App.Data.Facilities.FacilityGuideData;
type Boat = App.Data.Facilities.FacilityBoatData;
type Session = App.Data.Facilities.ActivitySessionData;
type View = 'day' | 'week';

const slotKey = (slot: Slot) =>
    `${slot.date}|${slot.facilityId}|${slot.startsAt}|${slot.endsAt}`;

/** The `?session=` key of a slot: `{facility id}.{Y-m-d}.{H:i}-{H:i}`. */
const sessionKeyOf = (slot: Slot) =>
    `${slot.facilityId}.${slot.date}.${slot.startsAt}-${slot.endsAt}`;

/** The page's URL: Week is the default and leaves `view` out. */
const pageUrl = (date: string, view: View, session?: string | null) =>
    index.url(undefined, {
        query: {
            date,
            ...(view === 'day' ? { view } : {}),
            ...(session ? { session } : {}),
        },
    });

/** "30 Nov – 6 Dec 2026" for a week. */
function weekLabel(from: string, to: string): string {
    const format = (date: string, options: Intl.DateTimeFormatOptions) =>
        new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
            ...options,
            timeZone: 'UTC',
        });

    return `${format(from, { day: 'numeric', month: 'short' })} – ${format(to, { day: 'numeric', month: 'short', year: 'numeric' })}`;
}

/**
 * Front desk › Overview › Activity Calendar: the booked activity sessions of one week, as a Week board of cards (the
 * default) or the Day table of one date. A session with no Tentative or Confirmed booking does not show, so a day with
 * none stays blank; **+ Book** in the header books any activity. The server sends the whole week, so switching views, or days inside the week, is a
 * client-side visit; moving to another week asks the server. A card or the Day view's list button opens the Session
 * Sheet, kept in the URL as `?session=`. The activity filter hides activities in both views, remembered in this
 * browser. See docs/33-facilities/07-activities.md#activity-calendar.
 */
export default function ActivityCalendar({
    date,
    view,
    from,
    to,
    today,
    weekendDays,
    slots,
    activities,
    canAssign,
    canViewList,
    canViewReservations,
    canViewEvents,
    canManageEvents,
    canBookWalkIn,
    tourFacilityIds,
    canViewSessionGuests,
    currency,
    guides,
    boats,
    sessionKey,
    session,
}: {
    date: string;
    view: View;
    from: string;
    to: string;
    today: string;
    weekendDays: number[];
    slots: Slot[];
    activities: App.Data.Facilities.FacilityFilterOptionData[];
    canAssign: boolean;
    canViewList: boolean;
    canViewReservations: boolean;
    canViewEvents: boolean;
    canManageEvents: boolean;
    canBookWalkIn: boolean;
    /** The facilities a day tour runs on. */
    tourFacilityIds: number[];
    /** `reservations.view` or `events.view`: who is on a session. Without it no Session Sheet opens. */
    canViewSessionGuests: boolean;
    currency: App.Data.Property.CurrencyData | null;
    guides: Guide[];
    boats: Boat[];
    sessionKey: string | null;
    session: Session | null;
}) {
    const [openKey, setOpenKey] = useState<string | null>(sessionKey);
    const openSlot =
        openKey === null
            ? null
            : (slots.find((slot) => sessionKeyOf(slot) === openKey) ?? null);
    // The sheet opens at once; until the server answers for this key, the `session` prop is null or another session's.
    const loadingSession = openKey !== null && openKey !== sessionKey;
    const [bookingCell, setBookingCell] = useState<TimelineBookingCell | null>(
        null,
    );
    const canBook =
        canAssign && (canViewReservations || canViewEvents || canBookWalkIn);
    const openSession = canViewSessionGuests
        ? (slot: Slot) => showSession(sessionKeyOf(slot))
        : undefined;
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
                : `${boat.name} (${boat.seats} seats)`,
        active: boat.active,
    }));
    const [storedHidden, setHidden] = useHiddenActivities();
    const availableIds = activities
        .filter((activity) => activity.available)
        .map((activity) => activity.id);
    // Only available activities can be hidden: an unavailable one shows only its live bookings, which always show.
    const hidden = knownHidden(availableIds, storedHidden);
    const visible = bookedSlots(slots).filter(
        (slot) => !hidden.includes(slot.facilityId),
    );
    const daySlots = visible.filter((slot) => slot.date === date);
    const shown = view === 'day' ? daySlots : visible;
    const summary = sessionSummary(shown);

    /** Another day or view: inside the loaded week it makes no request. */
    const go = (nextDate: string, nextView: View) => {
        setOpenKey(null);

        if (nextDate >= from && nextDate <= to) {
            router.replace({
                url: pageUrl(nextDate, nextView),
                props: (current) => ({
                    ...current,
                    date: nextDate,
                    view: nextView,
                    session: null,
                    sessionKey: null,
                }),
                preserveScroll: true,
                preserveState: true,
            });

            return;
        }

        router.get(pageUrl(nextDate, nextView), {}, { preserveScroll: true });
    };
    const step = (direction: 1 | -1) =>
        go(shiftDay(date, direction * (view === 'day' ? 1 : 7)), view);

    const showSession = (key: string | null) => {
        setOpenKey(key);
        router.get(
            pageUrl(date, view, key),
            {},
            {
                only: ['session', 'sessionKey'],
                preserveState: true,
                preserveScroll: true,
                replace: key === null,
            },
        );
    };

    const save = (slot: Slot, change: CrewChange) => {
        const guideId =
            change.guideId === undefined ? slot.guideId : change.guideId;
        const boatmanId =
            change.boatmanId === undefined ? slot.boatmanId : change.boatmanId;
        const boatId =
            change.boatId === undefined ? slot.boatId : change.boatId;

        return router
            .optimistic<{ slots: Slot[]; session: Session | null }>((props) => {
                const picked = (item: Slot): Slot =>
                    slotKey(item) === slotKey(slot)
                        ? {
                              ...item,
                              guideId,
                              boatmanId,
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
                    facility_boatman_id: boatmanId,
                    facility_boat_id: boatId,
                },
                { preserveScroll: true },
            );
    };

    const isDay = view === 'day';

    return (
        <>
            <Head title="Activity Calendar" />

            <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Activity Calendar"
                    description={
                        summary ||
                        (isDay
                            ? 'Booked activity sessions of the day, with their guide and boat.'
                            : 'Booked activity sessions of the week. Click a session to see who is going.')
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <ToggleGroup
                                variant="outline"
                                spacing={0}
                                value={[view]}
                                onValueChange={(value) =>
                                    value[0] && go(date, value[0] as View)
                                }
                                aria-label="View"
                            >
                                <ToggleGroupItem value="day">
                                    <CalendarDays data-icon="inline-start" />
                                    Day
                                </ToggleGroupItem>
                                <ToggleGroupItem value="week">
                                    <CalendarRange data-icon="inline-start" />
                                    Week
                                </ToggleGroupItem>
                            </ToggleGroup>
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label={
                                    isDay ? 'Previous day' : 'Previous week'
                                }
                                onClick={() => step(-1)}
                            >
                                <ChevronLeft />
                            </Button>
                            {isDay ? (
                                <DatePicker
                                    value={date}
                                    onChange={(next) => next && go(next, view)}
                                    className="w-auto"
                                />
                            ) : (
                                <span className="text-sm font-medium tabular-nums">
                                    {weekLabel(from, to)}
                                </span>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                size="icon"
                                aria-label={isDay ? 'Next day' : 'Next week'}
                                onClick={() => step(1)}
                            >
                                <ChevronRight />
                            </Button>
                            {(isDay
                                ? date !== today
                                : today < from || today > to) && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => go(today, view)}
                                >
                                    Today
                                </Button>
                            )}
                            {canBook && (
                                <Button
                                    type="button"
                                    onClick={() =>
                                        setBookingCell({
                                            facilityId: null,
                                            facilityName: null,
                                            date,
                                        })
                                    }
                                >
                                    <Plus data-icon="inline-start" />
                                    Book
                                </Button>
                            )}
                        </div>
                    }
                />

                {availableIds.length > 1 && (
                    <FacilityFilterField
                        id="activity-filter"
                        items={activities}
                        hidden={hidden}
                        onHiddenChange={setHidden}
                        copy={{
                            label: 'Activities',
                            itemLabel: 'Activity',
                            allLabel: 'All activities',
                            sheetDescription:
                                'Tick the activities to show on the calendar. This browser remembers your choice.',
                        }}
                    />
                )}

                {shown.length === 0 ? (
                    <EmptyState
                        icon={Tent}
                        title={
                            isDay
                                ? 'No activities booked on this day.'
                                : 'No activities booked this week.'
                        }
                        description={
                            canBook
                                ? 'Use + Book to book an activity for a guest or a walk-in.'
                                : 'Booked activity sessions show here.'
                        }
                    />
                ) : isDay ? (
                    // The page has a fixed height: the Day view scrolls in this box, with its own default table look.
                    <div className="min-h-0 flex-1 overflow-y-auto">
                        <ActivityDayTable
                            slots={daySlots}
                            guides={guideItems}
                            boats={boatItems}
                            canAssign={canAssign}
                            onPick={save}
                            onOpen={openSession}
                        />
                    </div>
                ) : (
                    <ActivityWeekGrid
                        from={from}
                        today={today}
                        weekendDays={weekendDays}
                        slots={visible}
                        guides={guideItems}
                        boats={boatItems}
                        onOpen={openSession}
                    />
                )}
            </div>

            <ActivitySessionSheet
                open={openKey !== null && bookingCell === null}
                loading={loadingSession}
                session={session}
                pickedSlot={openSlot}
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
                canBookWalkIn={canBookWalkIn}
                tourFacilityIds={tourFacilityIds}
                currency={currency}
            />
        </>
    );
}

ActivityCalendar.layout = {
    // The header and filter stay put; only the calendar box scrolls, as on the Timeline View.
    variant: 'fixed',
    breadcrumbs: [{ title: 'Activity Calendar', href: index() }],
};
