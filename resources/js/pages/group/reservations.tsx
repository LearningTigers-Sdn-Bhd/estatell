import { Head, router } from '@inertiajs/react';
import { CalendarDays, LogIn, LogOut } from 'lucide-react';
import { useMemo, useState } from 'react';
import { formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { FilterMenu } from '@/components/pms/filter-menu';
import {
    ReservationPeekSheet,
    type PeekTarget,
} from '@/components/pms/group/reservation-peek-sheet';
import {
    PaginationFooter,
    toPaginationData,
} from '@/components/pms/pagination-footer';
import { ReportExportMenu } from '@/components/pms/reports/report-export-menu';
import { MovementMode } from '@/components/pms/reservations/movement-mode';
import { ReservationCard } from '@/components/pms/reservations/reservation-card';
import { ReservationFiltersBar } from '@/components/pms/reservations/reservation-filters';
import { ReservationGroupHeading } from '@/components/pms/reservations/reservation-group-heading';
import type { ReservationFilterOptions } from '@/components/pms/reservations/reservation-filters';
import { ReservationList } from '@/components/pms/reservations/reservation-list';
import {
    exportRange,
    hasActiveFilters,
    NO_VIEW_DEFAULTS,
    reservationQuery,
    resetFilters,
    tabQuery,
} from '@/components/pms/reservations/reservation-query';
import type {
    GroupingOption,
    ReservationFilters,
    ReservationGrouping,
    ReservationView,
    ViewDefaults,
} from '@/components/pms/reservations/reservation-query';
import type { SortOption } from '@/components/pms/reservations/reservation-sort-menu';
import { useReservationView } from '@/components/pms/reservations/use-reservation-view';
import { viewIcons } from '@/components/pms/reservations/view-icons';
import { TabLinks } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { Button } from '@/components/ui/button';
import { dashboard as groupDashboard, reservations } from '@/routes/group';
import {
    pdf as exportPdf,
    spreadsheet as exportSpreadsheet,
} from '@/routes/group/reservations/export';

type Group = { id: number; name: string };
type Item = App.Data.Reservations.ReservationListItemData;
type Query = ReturnType<typeof reservationQuery>;

type Props = {
    group: Group;
    reservations: Illuminate.LengthAwarePaginator<number, Item>;
    /** The built-in views as tabs, each with its count. Group mode has no saved views. */
    views: App.Data.Reservations.ReservationViewData[];
    openView: App.Data.Reservations.ReservationViewData;
    statusOptions: App.Data.Reservations.ReservationStatusCountData[];
    /** The business date of the first property listed. The quick dates count from it. */
    quickDatesFrom: string;
    movementDate: string | null;
    /** Each property's business date, only when they differ. */
    businessDates: { name: string; date: string }[];
    filters: ReservationFilters;
    /** The picked property's code, or empty for every property. */
    property: string;
    properties: EnumOption[];
    /** The properties whose role does not show reservations. */
    leftOut: string[];
    remarkKinds: EnumOption[];
    sort: string;
    sorts: SortOption[];
    /** The field that heads the list (Property by default), and the fields of the Group menu. */
    groupBy: ReservationGrouping;
    groupings: GroupingOption[];
    /** The headings of this page with their rows. Empty when the list is not grouped. */
    groups: App.Data.Reservations.ReservationGroupData[];
    /** Empty until one property is picked: their values belong to one property. */
    sources: App.Data.Reservations.BookingSourceOptionData[];
    filterOptions: ReservationFilterOptions;
    /** The currency of every property listed, or null when they differ. */
    currency: App.Data.Property.CurrencyData | null;
    hasReservations: boolean;
    /** The default fields with Property first. */
    layout: App.Data.Reports.ReportLayoutData;
};

/** A query with the picked property, which every link of the page keeps. */
function withProperty(query: Query, property: string): Query {
    return property === ''
        ? query
        : { ...query, filter: { ...query.filter, property } };
}

/**
 * Group › Reservations: the property list's built-in tabs, toolbar and filters over every property the role shows
 * reservations of. Property narrows the list to one property and brings back its own filters. A row or card opens the
 * booking in a side panel. See docs/12-reservations/18-list-views.md#phase-5-group-mode.
 */
export default function GroupReservations({
    group,
    reservations: page,
    views,
    openView,
    statusOptions,
    quickDatesFrom: businessDate,
    movementDate,
    businessDates,
    filters,
    property,
    properties,
    leftOut,
    remarkKinds,
    sort,
    sorts,
    groupBy,
    groupings,
    groups,
    sources,
    filterOptions,
    currency,
    hasReservations,
    layout,
}: Props) {
    const [view, setView] = useReservationView();
    const [peek, setPeek] = useState<PeekTarget>(null);
    /** The folded groups as "field:key", so they stay folded on another page but not under another field. */
    const [folded, setFolded] = useState<ReadonlySet<string>>(new Set());
    const isFolded = (key: string) => folded.has(`${groupBy}:${key}`);
    const toggleGroup = (key: string) =>
        setFolded((current) => {
            const next = new Set(current);
            const id = `${groupBy}:${key}`;

            if (!next.delete(id)) {
                next.add(id);
            }

            return next;
        });
    const fields = useMemo(
        () =>
            new Set(
                layout.columns
                    .filter((one) => one.visible)
                    .map((one) => one.key),
            ),
        [layout],
    );
    const url = (query: Query, picked: string = property) =>
        reservations.url(
            { propertyGroup: group.id },
            { query: withProperty(query, picked) },
        );

    const visit = (changes: {
        filters?: Partial<ReservationFilters>;
        sort?: string;
        groupBy?: ReservationGrouping;
        reset?: boolean;
        property?: string;
        defaults?: ViewDefaults;
    }) =>
        router.get(
            url(
                reservationQuery({
                    filters: changes.reset
                        ? resetFilters(filters, openView)
                        : { ...filters, ...changes.filters },
                    sort:
                        changes.sort ?? (changes.reset ? openView.sort : sort),
                    groupBy:
                        changes.groupBy ??
                        (changes.reset ? openView.groupBy : groupBy),
                    view,
                    defaults: changes.defaults ?? openView,
                }),
                changes.property ?? property,
            ),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const tabs: TabLink[] = views.map((tab) => ({
        value: tab.key,
        title: tab.name,
        label: (
            <>
                {tab.name}
                <span className="text-muted-foreground tabular-nums">
                    {tab.count}
                </span>
            </>
        ),
        icon: viewIcons[tab.icon],
        href: url(
            tabQuery(
                { filters, sort, view, groupBy, defaults: openView },
                tab.key,
            ),
        ),
    }));
    const open = (item: Item) => {
        if (item.propertyCode) {
            setPeek({
                propertyCode: item.propertyCode,
                reservationId: item.id,
            });
        }
    };
    const pagination = toPaginationData(page.meta);
    const clearFilters = () =>
        visit({
            filters: {
                search: '',
                tab: 'all',
                statuses: [],
                sources: [],
                companies: [],
                salesPeople: [],
                marketSegments: [],
                remarks: [],
                movement: '',
                day: '',
                stay: { mode: 'default', from: null, to: null },
            },
            defaults: NO_VIEW_DEFAULTS,
            property: '',
        });
    const range = exportRange(filters, movementDate);
    /** The screen as the export routes read it: the list's filters with the property, and its grouping. */
    const exportQuery = withProperty(
        reservationQuery({ filters, sort, groupBy, view, defaults: openView }),
        property,
    );
    const movementDay =
        movementDate === null || movementDate === businessDate
            ? 'today'
            : `on ${formatDate(movementDate)}`;
    const departures = openView.rule === 'departures';
    const empty =
        movementDate !== null ? (
            <EmptyState
                icon={departures ? LogOut : LogIn}
                title={
                    filters.movement === 'all'
                        ? `No ${departures ? 'departures' : 'arrivals'} ${movementDay}`
                        : `No ${departures ? 'departures' : 'arrivals'} left ${movementDay}`
                }
            />
        ) : hasActiveFilters(filters, openView) || property !== '' ? (
            <EmptyState
                icon={CalendarDays}
                title="No reservations match these filters"
                action={
                    <Button variant="outline" onClick={clearFilters}>
                        Clear filters
                    </Button>
                }
            />
        ) : (
            <EmptyState
                icon={CalendarDays}
                title={
                    hasReservations
                        ? 'No upcoming reservations'
                        : 'No reservations yet'
                }
            />
        );
    const cardGrid = (items: Item[]) => (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            {items.map((reservation) => (
                <ReservationCard
                    key={reservation.rowKey}
                    reservation={reservation}
                    fields={fields}
                    withDietary={filters.remarks.includes('dietary')}
                    onOpen={() => open(reservation)}
                />
            ))}
        </div>
    );
    const cards =
        page.data.length === 0 ? (
            empty
        ) : groups.length === 0 ? (
            cardGrid(page.data)
        ) : (
            <div className="flex flex-col gap-6">
                {groups.map((group) => (
                    <section key={group.key} className="flex flex-col gap-3">
                        <h2 className="flex">
                            <ReservationGroupHeading
                                group={group}
                                folded={isFolded(group.key)}
                                onToggle={() => toggleGroup(group.key)}
                            />
                        </h2>
                        {!isFolded(group.key) &&
                            cardGrid(
                                page.data.filter((reservation) =>
                                    group.rowKeys.includes(reservation.rowKey),
                                ),
                            )}
                    </section>
                ))}
            </div>
        );

    return (
        <>
            <Head title={`${group.name} reservations`} />

            <div className="flex flex-1 flex-col gap-4 p-4 lg:min-h-0">
                <TabLinks
                    tabs={tabs}
                    activeTab={filters.tab}
                    panelWidth="full"
                    className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                    panelClassName="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                >
                    <ReservationFiltersBar
                        filters={filters}
                        sort={sort}
                        sorts={sorts}
                        groupBy={groupBy}
                        groupings={groupings}
                        sources={sources}
                        filterOptions={filterOptions}
                        remarkKinds={remarkKinds}
                        statusOptions={
                            openView.rule === 'all' ? statusOptions : null
                        }
                        defaults={openView}
                        view={view}
                        businessDate={businessDate}
                        movementDate={movementDate}
                        onChange={(changes) => visit({ filters: changes })}
                        onSortChange={(next) => visit({ sort: next })}
                        onGroupByChange={(next) => visit({ groupBy: next })}
                        onViewChange={(next: ReservationView) => setView(next)}
                        onReset={() => visit({ reset: true })}
                        leadingFilters={
                            properties.length > 1 && (
                                <FilterMenu
                                    label="Property"
                                    options={[
                                        { value: '', label: 'All' },
                                        ...properties,
                                    ]}
                                    value={property}
                                    onValueChange={(next) =>
                                        visit({
                                            property: next,
                                            filters: {
                                                sources: [],
                                                companies: [],
                                                salesPeople: [],
                                                marketSegments: [],
                                            },
                                        })
                                    }
                                />
                            )
                        }
                        exportMenu={
                            <ReportExportMenu
                                iconOnPhone
                                report="reservations"
                                dates={'blocked' in range ? {} : range}
                                filter={exportQuery.filter ?? {}}
                                params={
                                    exportQuery.group_by === undefined
                                        ? {}
                                        : { group_by: exportQuery.group_by }
                                }
                                sort={sort}
                                rowKeys={[]}
                                pdfUrl={exportPdf.url({
                                    propertyGroup: group.id,
                                })}
                                spreadsheetUrl={exportSpreadsheet.url({
                                    propertyGroup: group.id,
                                })}
                                blockedReason={
                                    'blocked' in range
                                        ? range.blocked
                                        : undefined
                                }
                            />
                        }
                    />

                    {movementDate !== null && (
                        <MovementMode
                            departures={departures}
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

                    {businessDates.length > 0 && (
                        <p className="text-sm text-muted-foreground">
                            Today is each property&apos;s business date:{' '}
                            {businessDates
                                .map(
                                    (one) =>
                                        `${one.name} ${formatDate(one.date)}`,
                                )
                                .join(', ')}
                            .
                        </p>
                    )}

                    {leftOut.length > 0 && (
                        <p className="text-sm text-muted-foreground">
                            Not included: {leftOut.join(', ')}. Your role there
                            does not show reservations.
                        </p>
                    )}

                    <div className="relative flex flex-col gap-4 lg:-mx-4 lg:-mt-1 lg:-mb-4 lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:px-4 lg:pt-1 lg:pb-4">
                        {view === 'list' ? (
                            <>
                                <div className="hidden lg:block">
                                    <ReservationList
                                        reservations={page.data}
                                        withDietary={filters.remarks.includes(
                                            'dietary',
                                        )}
                                        currency={currency}
                                        layout={layout}
                                        groups={groups}
                                        isFolded={isFolded}
                                        onToggleGroup={toggleGroup}
                                        sort={sort}
                                        onSortChange={(next) =>
                                            visit({ sort: next })
                                        }
                                        pagination={pagination}
                                        empty={empty}
                                        onRowClick={open}
                                    />
                                </div>
                                <div className="flex flex-col gap-4 lg:hidden">
                                    {cards}
                                    <PaginationFooter pagination={pagination} />
                                </div>
                            </>
                        ) : (
                            <>
                                {cards}
                                <PaginationFooter pagination={pagination} />
                            </>
                        )}
                    </div>
                </TabLinks>
            </div>

            <ReservationPeekSheet
                groupId={group.id}
                target={peek}
                onClose={() => setPeek(null)}
            />
        </>
    );
}

GroupReservations.layout = (props: { group: Group }) => ({
    breadcrumbs: [
        {
            title: props.group.name,
            href: groupDashboard({ propertyGroup: props.group.id }),
        },
        {
            title: 'Reservations',
            href: reservations({ propertyGroup: props.group.id }),
        },
    ],
});
