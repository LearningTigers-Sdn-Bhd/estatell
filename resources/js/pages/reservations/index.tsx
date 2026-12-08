import { Head, router } from '@inertiajs/react';
import {
    CalendarDays,
    ConciergeBell,
    LogIn,
    LogOut,
    Utensils,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useCallback } from 'react';
import { DateText } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { MovementMode } from '@/components/pms/reservations/movement-mode';
import { NewBookingMenu } from '@/components/pms/reservations/new-booking-menu';
import {
    PaginationFooter,
    toPaginationData,
} from '@/components/pms/pagination-footer';
import { ReservationCard } from '@/components/pms/reservations/reservation-card';
import { ReservationFiltersBar } from '@/components/pms/reservations/reservation-filters';
import { ReservationList } from '@/components/pms/reservations/reservation-list';
import type { SortOption } from '@/components/pms/reservations/reservation-view-menu';
import {
    hasActiveFilters,
    reservationQuery,
    resetFilters,
} from '@/components/pms/reservations/reservation-query';
import type {
    ReservationFilters,
    ReservationView,
} from '@/components/pms/reservations/reservation-query';
import { useReservationView } from '@/components/pms/reservations/use-reservation-view';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/reservations';

type Item = App.Data.Reservations.ReservationListItemData;

type Props = {
    reservations: Illuminate.LengthAwarePaginator<number, Item>;
    /** The tabs: All, Arrivals, Departures, In house and Diet, each with its count. */
    statusCounts: App.Data.Reservations.ReservationStatusCountData[];
    /** The Status filter options of the All tab, each with its count. */
    statusOptions: App.Data.Reservations.ReservationStatusCountData[];
    /** The business date of an open Arrivals or Departures tab, otherwise null. These tabs skip the stay filter. */
    movementDate: string | null;
    filters: ReservationFilters;
    sort: string;
    /** The Sort by fields of the View menu. */
    sorts: SortOption[];
    sources: App.Data.Reservations.BookingSourceOptionData[];
    /** The Remarks filter options: the remark kinds. */
    remarkKinds: EnumOption[];
    currency: App.Data.Property.CurrencyData | null;
    hasReservations: boolean;
    canManage: boolean;
    canImport: boolean;
    /** Whether a package of the property has an itinerary, so the New menu offers Package booking. */
    hasPackageItineraries: boolean;
};

const statusIcons: Record<string, LucideIcon> = {
    '': CalendarDays,
    arrivals: LogIn,
    departures: LogOut,
    in_house: ConciergeBell,
    dietary: Utensils,
};

/**
 * One tab per status with its count, for the tab bar and the breadcrumbs. Each tab keeps the other filters and the
 * sort. The breadcrumbs pass no view, so their links open the default view.
 */
function reservationTabs(
    statusCounts: Props['statusCounts'],
    filters: ReservationFilters,
    sort: string,
    view: ReservationView = 'cards',
): TabLink[] {
    return statusCounts.map((tab) => ({
        value: tab.value === '' ? 'all' : tab.value,
        title: tab.label,
        label: (
            <>
                {tab.label}
                <span className="text-muted-foreground tabular-nums">
                    {tab.count}
                </span>
            </>
        ),
        icon: statusIcons[tab.value] ?? CalendarDays,
        href: index.url(undefined, {
            query: reservationQuery({
                filters: {
                    ...filters,
                    status: tab.value,
                    statuses: tab.value === '' ? filters.statuses : [],
                },
                sort,
                view,
            }),
        }),
    }));
}

export default function ReservationsIndex({
    reservations,
    statusCounts,
    statusOptions,
    movementDate,
    filters,
    sort,
    sorts,
    sources,
    remarkKinds,
    currency,
    hasReservations,
    canManage,
    canImport,
    hasPackageItineraries,
}: Props) {
    const [view, setView] = useReservationView();

    const visit = useCallback(
        (changes: {
            filters?: Partial<ReservationFilters>;
            sort?: string;
            reset?: boolean;
        }) => {
            router.get(
                index.url(undefined, {
                    query: reservationQuery({
                        filters: changes.reset
                            ? resetFilters(filters)
                            : { ...filters, ...changes.filters },
                        sort: changes.sort ?? sort,
                        view,
                    }),
                }),
                {},
                { preserveState: true, preserveScroll: true, replace: true },
            );
        },
        [filters, sort, view],
    );

    const tabs = reservationTabs(statusCounts, filters, sort, view);

    const pagination = toPaginationData(reservations.meta);
    const clearFilters = () =>
        visit({
            filters: {
                search: '',
                status: '',
                statuses: [],
                source: '',
                remark: '',
                movement: '',
                stay: { mode: 'default', from: null, to: null },
            },
        });
    const showAllDates = () =>
        visit({
            filters: { stay: { mode: 'all', from: null, to: null } },
        });
    const empty =
        movementDate !== null ? (
            filters.movement === 'all' ? (
                <EmptyState
                    icon={filters.status === 'departures' ? LogOut : LogIn}
                    title={
                        filters.status === 'departures'
                            ? 'No departures today'
                            : 'No arrivals today'
                    }
                />
            ) : (
                <EmptyState
                    icon={filters.status === 'departures' ? LogOut : LogIn}
                    title={
                        filters.status === 'departures'
                            ? 'No departures left today'
                            : 'No arrivals left today'
                    }
                    description="Guests leave To do once they are checked in or out. Everyone shows them all."
                />
            )
        ) : hasActiveFilters(filters) ? (
            <EmptyState
                icon={CalendarDays}
                title="No reservations match these filters"
                action={
                    <Button variant="outline" onClick={clearFilters}>
                        Clear filters
                    </Button>
                }
            />
        ) : hasReservations ? (
            <EmptyState
                icon={CalendarDays}
                title="No upcoming reservations"
                description="Reservations that ended before the business date are hidden."
                action={
                    <Button variant="outline" onClick={showAllDates}>
                        Show all dates
                    </Button>
                }
            />
        ) : (
            <EmptyState
                icon={CalendarDays}
                title="No reservations yet"
                description="Bookings you take appear here."
            />
        );
    const showsDefaultHint =
        filters.status === '' &&
        (filters.statuses.includes('completed') ||
            filters.statuses.includes('cancelled')) &&
        filters.stay.mode === 'default';
    const cards = (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            {reservations.data.map((reservation) => (
                <ReservationCard
                    key={reservation.id}
                    reservation={reservation}
                />
            ))}
        </div>
    );

    return (
        <>
            <Head title="Reservations" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Reservations"
                    actions={
                        canManage ? (
                            <NewBookingMenu
                                canImport={canImport}
                                hasPackageItineraries={hasPackageItineraries}
                            />
                        ) : undefined
                    }
                />

                <TabLinks
                    tabs={tabs}
                    activeTab={filters.status === '' ? 'all' : filters.status}
                    panelWidth="full"
                    className="flex flex-col gap-4"
                    panelClassName="flex flex-col gap-4"
                >
                    <ReservationFiltersBar
                        filters={filters}
                        sort={sort}
                        sorts={sorts}
                        sources={sources}
                        remarkKinds={remarkKinds}
                        statusOptions={
                            filters.status === '' ? statusOptions : null
                        }
                        view={view}
                        showStay={movementDate === null}
                        onChange={(changes) => visit({ filters: changes })}
                        onSortChange={(next) => visit({ sort: next })}
                        onViewChange={(next: ReservationView) => setView(next)}
                        onReset={() => visit({ reset: true })}
                    />

                    {movementDate !== null && (
                        <MovementMode
                            departures={filters.status === 'departures'}
                            everyone={filters.movement === 'all'}
                            date={movementDate}
                            onChange={(everyone) =>
                                visit({
                                    filters: {
                                        movement: everyone ? 'all' : '',
                                    },
                                })
                            }
                        />
                    )}

                    {showsDefaultHint && (
                        <p className="text-sm text-muted-foreground">
                            Showing stays from{' '}
                            <DateText date={filters.stay.from} />.{' '}
                            <Button
                                variant="link"
                                className="h-auto p-0"
                                onClick={showAllDates}
                            >
                                Show all dates
                            </Button>
                        </p>
                    )}

                    {view === 'list' ? (
                        <>
                            <div className="hidden lg:block">
                                <ReservationList
                                    reservations={reservations.data}
                                    withDietary={filters.status === 'dietary'}
                                    currency={currency}
                                    sort={sort}
                                    onSortChange={(next) =>
                                        visit({ sort: next })
                                    }
                                    pagination={pagination}
                                    empty={empty}
                                />
                            </div>
                            <div className="flex flex-col gap-4 lg:hidden">
                                {reservations.data.length > 0 ? cards : empty}
                                <PaginationFooter pagination={pagination} />
                            </div>
                        </>
                    ) : (
                        <>
                            {reservations.data.length > 0 ? cards : empty}
                            <PaginationFooter pagination={pagination} />
                        </>
                    )}
                </TabLinks>
            </div>
        </>
    );
}

ReservationsIndex.layout = (
    props: Pick<Props, 'statusCounts' | 'filters' | 'sort'>,
) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Reservations', href: index() }],
        reservationTabs(props.statusCounts, props.filters, props.sort),
        props.filters.status === '' ? 'all' : props.filters.status,
    ),
});
