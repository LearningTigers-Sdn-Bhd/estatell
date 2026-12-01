import { Head, router } from '@inertiajs/react';
import {
    CalendarDays,
    CalendarRange,
    ChevronLeft,
    ChevronRight,
    Tent,
} from 'lucide-react';
import { useState } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { EmptyState } from '@/components/pms/empty-state';
import { ActivityDayTable } from '@/components/pms/facilities/activity-day-table';
import {
    hiddenAfter,
    knownHidden,
    shownActivities,
    useHiddenActivities,
} from '@/components/pms/facilities/activity-filter';
import { ActivitySessionSheet } from '@/components/pms/facilities/activity-session-sheet';
import {
    sessionSummary,
    shiftDay,
} from '@/components/pms/facilities/activity-week';
import { ActivityWeekGrid } from '@/components/pms/facilities/activity-week-grid';
import { TimelineBookFacility } from '@/components/pms/facilities/timeline-book-facility';
import type { TimelineBookingCell } from '@/components/pms/facilities/timeline-book-facility';
import { MultiCombobox } from '@/components/pms/multi-combobox';
import type { MultiComboboxOption } from '@/components/pms/multi-combobox';
import { PageHeader } from '@/components/pms/page-header';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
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
 * Front desk › Overview › Activity Calendar: the activity sessions of one week, as a Week board of cards (the default)
 * or the Day table of one date. The server sends the whole week, so switching views, or days inside the week, is a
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
    slots,
    activities,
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
    view: View;
    from: string;
    to: string;
    today: string;
    slots: Slot[];
    activities: MultiComboboxOption[];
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
    const [storedHidden, setHidden] = useHiddenActivities();
    const activityIds = activities.map((activity) => activity.value);
    const hidden = knownHidden(activityIds, storedHidden);
    const visible = slots.filter((slot) => !hidden.includes(slot.facilityId));
    const daySlots = visible.filter((slot) => slot.date === date);
    const shown = view === 'day' ? daySlots : visible;
    const summary = [
        sessionSummary(shown),
        hidden.length > 0
            ? `${hidden.length} ${hidden.length === 1 ? 'activity' : 'activities'} hidden`
            : null,
    ]
        .filter(Boolean)
        .join(' · ');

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
                onStart: () => setLoadingSession(key !== null),
                onFinish: () => setLoadingSession(false),
            },
        );
    };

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

    const isDay = view === 'day';

    return (
        <>
            <Head title="Activity Calendar" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Activity Calendar"
                    description={
                        summary ||
                        (isDay
                            ? 'Activity sessions of the day, with their guide and boat.'
                            : 'Activity sessions of the week. Click a session to see who is going.')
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
                        </div>
                    }
                />

                {activities.length > 1 && (
                    <div className="flex flex-wrap items-center gap-2">
                        <Label htmlFor="activity-filter">Activities</Label>
                        <div className="min-w-64 flex-1">
                            <MultiCombobox
                                id="activity-filter"
                                name="activities"
                                items={activities}
                                value={shownActivities(activityIds, hidden)}
                                onValueChange={(shownIds) =>
                                    setHidden(
                                        hiddenAfter(activityIds, shownIds),
                                    )
                                }
                                placeholder="All activities"
                                emptyLabel="No matching activities."
                            />
                        </div>
                        {hidden.length > 0 && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setHidden([])}
                            >
                                Show all
                            </Button>
                        )}
                    </div>
                )}

                {shown.length === 0 ? (
                    <EmptyState
                        icon={Tent}
                        title={
                            isDay
                                ? 'No activity sessions on this day.'
                                : 'No activity sessions this week.'
                        }
                        description="Add sessions in Settings › Activities, or book one for a guest."
                    />
                ) : isDay ? (
                    <ActivityDayTable
                        slots={daySlots}
                        guides={guideItems}
                        boats={boatItems}
                        canAssign={canAssign}
                        onPick={save}
                        onOpen={(slot) => showSession(sessionKeyOf(slot))}
                    />
                ) : (
                    <ActivityWeekGrid
                        from={from}
                        today={today}
                        slots={visible}
                        guides={guideItems}
                        boats={boatItems}
                        onOpen={(slot) => showSession(sessionKeyOf(slot))}
                    />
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

ActivityCalendar.layout = {
    breadcrumbs: [{ title: 'Activity Calendar', href: index() }],
};
