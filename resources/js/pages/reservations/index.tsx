import { Head, Link, router } from '@inertiajs/react';
import { CalendarDays, ExternalLink, LogIn, LogOut, Plus } from 'lucide-react';
import { useCallback, useMemo, useState } from 'react';
import { DateText, formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { ReportExportMenu } from '@/components/pms/reports/report-export-menu';
import { ReportLayoutSheet } from '@/components/pms/reports/report-layout-sheet';
import { MovementMode } from '@/components/pms/reservations/movement-mode';
import { NewBookingMenu } from '@/components/pms/reservations/new-booking-menu';
import {
    PaginationFooter,
    toPaginationData,
} from '@/components/pms/pagination-footer';
import { ReservationCard } from '@/components/pms/reservations/reservation-card';
import { ReservationGroupHeading } from '@/components/pms/reservations/reservation-group-heading';
import { ReservationFiltersBar } from '@/components/pms/reservations/reservation-filters';
import type { ReservationFilterOptions } from '@/components/pms/reservations/reservation-filters';
import {
    LOCKED_FIELDS,
    ReservationList,
} from '@/components/pms/reservations/reservation-list';
import { canSaveDates } from '@/components/pms/reservations/quick-dates';
import type { SortOption } from '@/components/pms/reservations/reservation-sort-menu';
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
import {
    SavedViewOverlays,
    ViewTabMenu,
} from '@/components/pms/reservations/saved-view-controls';
import type { ViewOverlay } from '@/components/pms/reservations/saved-view-controls';
import { useReservationView } from '@/components/pms/reservations/use-reservation-view';
import { viewIcons } from '@/components/pms/reservations/view-icons';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { guestList } from '@/routes/reports';
import { index } from '@/routes/reservations';
import {
    pdf as exportPdf,
    preview as exportPreview,
    spreadsheet as exportSpreadsheet,
} from '@/routes/reservations/export';
import { screen as saveView } from '@/routes/reservations/views';
import {
    reset as resetFields,
    update as updateFields,
} from '@/routes/reservations/views/fields';

type Item = App.Data.Reservations.ReservationListItemData;

type Props = {
    reservations: Illuminate.LengthAwarePaginator<number, Item>;
    /** The tabs: the property's saved views that are not hidden, each with its count. */
    views: App.Data.Reservations.ReservationViewData[];
    /** The open view: the filters and sort it opens with. */
    openView: App.Data.Reservations.ReservationViewData;
    /** The hidden views, listed in each tab's ⋮ menu to show again. */
    hiddenViews: App.Data.Reservations.ReservationViewData[];
    /** `settings.manage`: the ⋮ menu of each tab and + New view. */
    canManageViews: boolean;
    viewIcons: EnumOption[];
    /** The Status filter options of the All rule, each with its count. */
    statusOptions: App.Data.Reservations.ReservationStatusCountData[];
    /** The business date, or today before go-live. The quick dates count from it. Not named `businessDate`: the shell shares that. */
    quickDatesFrom: string;
    /** The day of an open Arrivals or Departures view, otherwise null. These views skip the stay filter. */
    movementDate: string | null;
    filters: ReservationFilters;
    sort: string;
    /** The fields of the Sort menu. */
    sorts: SortOption[];
    /** The field that heads the list, and the fields of the Group menu. */
    groupBy: ReservationGrouping;
    groupings: GroupingOption[];
    /** The headings of this page with their reservations. Empty when the list is not grouped. */
    groups: App.Data.Reservations.ReservationGroupData[];
    sources: App.Data.Reservations.BookingSourceOptionData[];
    /** The Company, Sales person and Segment filter options: those a booking or a saved view uses. */
    filterOptions: ReservationFilterOptions;
    /** The Remarks filter options: the remark kinds. */
    remarkKinds: EnumOption[];
    currency: App.Data.Property.CurrencyData | null;
    hasReservations: boolean;
    canManage: boolean;
    canImport: boolean;
    /** Whether a package of the property has an itinerary, so the New menu offers Package booking. */
    hasPackageItineraries: boolean;
    /** The fields of the open view, its own or the property's: List view shows the visible ones in order; cards follow the card fields. */
    layout: App.Data.Reports.ReportLayoutData;
    /** `settings.manage`: the toolbar has the Fields button. */
    canEditLayout: boolean;
    /** `reports.view`: the Export menu links to the matching Guest list report. */
    canViewReports: boolean;
    orientationOptions: EnumOption[];
};

/** The Guest list report that matches a view's rule, by room: its tab and label. */
const guestListTabs: Partial<
    Record<App.Enums.ReservationViewRule, { tab: string; label: string }>
> = {
    arrivals: { tab: 'arrivals', label: 'Arrivals by room' },
    departures: { tab: 'departures', label: 'Departures by room' },
    in_house: { tab: 'in-house', label: 'In-house by room' },
};

/**
 * One tab per saved view with its count, for the tab bar and the breadcrumbs. Each tab keeps what the open page
 * changed from its view, Status filter aside (`tabQuery`). The breadcrumbs pass no view, so their links open the
 * default view.
 */
function reservationTabs(
    views: Props['views'],
    filters: ReservationFilters,
    sort: string,
    groupBy: ReservationGrouping,
    defaults: ViewDefaults,
    view: ReservationView = 'cards',
): TabLink[] {
    return views.map((tab) => ({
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
        href: index.url(undefined, {
            query: tabQuery(
                { filters, sort, view, groupBy, defaults },
                tab.key,
            ),
        }),
    }));
}

export default function ReservationsIndex({
    reservations,
    views,
    openView,
    hiddenViews,
    canManageViews,
    viewIcons: viewIconOptions,
    statusOptions,
    quickDatesFrom: businessDate,
    movementDate,
    filters,
    sort,
    sorts,
    groupBy,
    groupings,
    groups,
    sources,
    filterOptions,
    remarkKinds,
    currency,
    hasReservations,
    canManage,
    canImport,
    hasPackageItineraries,
    layout,
    canEditLayout,
    canViewReports,
    orientationOptions,
}: Props) {
    const [view, setView] = useReservationView();
    const [layoutDraft, setLayoutDraft] =
        useState<App.Data.Reports.ReportLayoutData | null>(null);
    const [viewOverlay, setViewOverlay] = useState<{
        name: ViewOverlay | null;
        view: Props['openView'];
    }>({ name: null, view: openView });
    /** The All view: its fields are the property's. */
    const isAllView = openView.key === 'all';
    const [savingView, setSavingView] = useState(false);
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
    const shownLayout = layoutDraft ?? layout;
    const fields = useMemo(
        () =>
            new Set(
                shownLayout.columns
                    .filter((one) => one.visible)
                    .map((one) => one.key),
            ),
        [shownLayout],
    );

    const visit = useCallback(
        (changes: {
            filters?: Partial<ReservationFilters>;
            sort?: string;
            groupBy?: ReservationGrouping;
            reset?: boolean;
            /** The view the visit lands on, when it is not the open one: Clear filters opens All. */
            defaults?: ViewDefaults;
        }) => {
            router.get(
                index.url(undefined, {
                    query: reservationQuery({
                        filters: changes.reset
                            ? resetFilters(filters, openView)
                            : { ...filters, ...changes.filters },
                        sort:
                            changes.sort ??
                            (changes.reset ? openView.sort : sort),
                        groupBy:
                            changes.groupBy ??
                            (changes.reset ? openView.groupBy : groupBy),
                        view,
                        defaults: changes.defaults ?? openView,
                    }),
                }),
                {},
                { preserveState: true, preserveScroll: true, replace: true },
            );
        },
        [filters, sort, groupBy, view, openView],
    );

    const tabs = reservationTabs(
        views,
        filters,
        sort,
        groupBy,
        openView,
        view,
    ).map((tab, at) => ({
        ...tab,
        menu: canManageViews ? (
            <ViewTabMenu
                view={views[at]}
                views={views}
                hiddenViews={hiddenViews}
                openKey={openView.key}
                onOverlay={(name) => setViewOverlay({ name, view: views[at] })}
            />
        ) : undefined,
    }));
    const { view: _view, ...screen } = reservationQuery({
        filters,
        sort,
        groupBy,
        view,
        defaults: openView,
    });
    const range = exportRange(filters, movementDate);
    const exportDates = 'blocked' in range ? null : range;
    const { stay: _stay, ...exportFilter } =
        reservationQuery({ filters, sort, view, defaults: openView }).filter ??
        {};
    const exportParams: Record<string, string> =
        screen.group_by === undefined ? {} : { group_by: screen.group_by };
    const guestListTab = canViewReports
        ? guestListTabs[openView.rule]
        : undefined;
    const guestListDate = movementDate ?? filters.stay.from;
    const exportMenu = (
        <ReportExportMenu
            report="reservations"
            dates={exportDates ?? {}}
            filter={exportFilter}
            params={exportParams}
            sort={sort}
            rowKeys={[]}
            pdfUrl={exportPdf.url()}
            spreadsheetUrl={exportSpreadsheet.url()}
            blockedReason={'blocked' in range ? range.blocked : undefined}
        >
            {guestListTab && guestListDate !== null && (
                <DropdownMenuItem
                    render={
                        <Link
                            href={guestList.url(undefined, {
                                query: {
                                    tab: guestListTab.tab,
                                    ...(guestListTab.tab === 'in-house'
                                        ? { date: guestListDate }
                                        : {
                                              from: guestListDate,
                                              to: guestListDate,
                                          }),
                                },
                            })}
                        />
                    }
                >
                    {guestListTab.label}
                    <ExternalLink aria-hidden className="ml-auto" />
                </DropdownMenuItem>
            )}
        </ReportExportMenu>
    );

    const saveScreen = () =>
        router.put(saveView.url({ viewKey: openView.key }), screen, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setSavingView(true),
            onSuccess: () => router.flushAll(),
            onFinish: () => setSavingView(false),
        });

    const pagination = toPaginationData(reservations.meta);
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
        });
    const showAllDates = () =>
        visit({
            filters: { stay: { mode: 'all', from: null, to: null } },
        });
    const movementDay =
        movementDate === null || movementDate === businessDate
            ? 'today'
            : `on ${formatDate(movementDate)}`;
    const empty =
        movementDate !== null ? (
            filters.movement === 'all' ? (
                <EmptyState
                    icon={openView.rule === 'departures' ? LogOut : LogIn}
                    title={
                        openView.rule === 'departures'
                            ? `No departures ${movementDay}`
                            : `No arrivals ${movementDay}`
                    }
                />
            ) : (
                <EmptyState
                    icon={openView.rule === 'departures' ? LogOut : LogIn}
                    title={
                        openView.rule === 'departures'
                            ? `No departures left ${movementDay}`
                            : `No arrivals left ${movementDay}`
                    }
                    description="Guests leave To do once they are checked in or out. Everyone shows them all."
                />
            )
        ) : hasActiveFilters(filters, openView) ? (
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
        openView.rule === 'all' &&
        (filters.statuses.includes('completed') ||
            filters.statuses.includes('cancelled')) &&
        filters.stay.mode === 'default' &&
        filters.stay.from !== null;
    const cardGrid = (items: Item[]) => (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            {items.map((reservation) => (
                <ReservationCard
                    key={reservation.rowKey}
                    reservation={reservation}
                    fields={fields}
                    withDietary={filters.remarks.includes('dietary')}
                />
            ))}
        </div>
    );
    const cards =
        groups.length === 0 ? (
            cardGrid(reservations.data)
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
                                reservations.data.filter((reservation) =>
                                    group.rowKeys.includes(reservation.rowKey),
                                ),
                            )}
                    </section>
                ))}
            </div>
        );

    return (
        <>
            <Head title="Reservations" />

            <div className="flex flex-1 flex-col gap-4 p-4 lg:min-h-0">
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
                    activeTab={filters.tab}
                    trailing={
                        canManageViews ? (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    setViewOverlay({
                                        name: 'new',
                                        view: openView,
                                    })
                                }
                            >
                                <Plus data-icon="inline-start" />
                                New view
                            </Button>
                        ) : undefined
                    }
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
                        onSave={canManageViews ? saveScreen : undefined}
                        saving={savingView}
                        onEditFields={
                            canEditLayout
                                ? () => setLayoutDraft(layout)
                                : undefined
                        }
                        exportMenu={exportMenu}
                    />

                    {movementDate !== null && (
                        <MovementMode
                            departures={openView.rule === 'departures'}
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

                    <div className="relative flex flex-col gap-4 lg:min-h-0 lg:flex-1 lg:overflow-y-auto">
                        {view === 'list' ? (
                            <>
                                <div className="hidden lg:block">
                                    <ReservationList
                                        reservations={reservations.data}
                                        withDietary={filters.remarks.includes(
                                            'dietary',
                                        )}
                                        currency={currency}
                                        layout={shownLayout}
                                        groups={groups}
                                        isFolded={isFolded}
                                        onToggleGroup={toggleGroup}
                                        sort={sort}
                                        onSortChange={(next) =>
                                            visit({ sort: next })
                                        }
                                        pagination={pagination}
                                        empty={empty}
                                    />
                                </div>
                                <div className="flex flex-col gap-4 lg:hidden">
                                    {reservations.data.length > 0
                                        ? cards
                                        : empty}
                                    <PaginationFooter pagination={pagination} />
                                </div>
                            </>
                        ) : (
                            <>
                                {reservations.data.length > 0 ? cards : empty}
                                <PaginationFooter pagination={pagination} />
                            </>
                        )}
                    </div>
                </TabLinks>
            </div>

            {canManageViews && (
                <SavedViewOverlays
                    overlay={viewOverlay.name}
                    view={viewOverlay.view}
                    onClose={() =>
                        setViewOverlay((current) => ({
                            ...current,
                            name: null,
                        }))
                    }
                    views={[...views, ...hiddenViews]}
                    openKey={openView.key}
                    icons={viewIconOptions}
                    screen={screen}
                    canSaveScreen={canSaveDates(
                        filters,
                        businessDate,
                        movementDate,
                    )}
                />
            )}

            {canEditLayout && layoutDraft && (
                <ReportLayoutSheet
                    open
                    onOpenChange={(next) => {
                        if (!next) {
                            setLayoutDraft(null);
                        }
                    }}
                    report="reservations"
                    reportLabel={openView.name}
                    saved={layout}
                    draft={layoutDraft}
                    onDraftChange={setLayoutDraft}
                    orientations={orientationOptions}
                    dates={{
                        ...exportDates,
                        ...Object.fromEntries(
                            Object.entries(exportFilter).map(
                                ([name, value]) => [`filter[${name}]`, value],
                            ),
                        ),
                        ...exportParams,
                        sort,
                    }}
                    urls={{
                        update: updateFields.url({ viewKey: openView.key }),
                        reset: resetFields.url({ viewKey: openView.key }),
                        preview: exportPreview.url(),
                    }}
                    resetDescription={
                        isAllView
                            ? "The property's fields go back to the default for everyone. Tabs with their own fields keep them."
                            : `${openView.name} follows the property's fields again, for everyone.`
                    }
                    onDone={() => {
                        router.flushAll();
                        setLayoutDraft(null);
                    }}
                    lockedKeys={LOCKED_FIELDS}
                    description={`${
                        isAllView
                            ? "These are the property's fields. Tabs without their own fields follow them."
                            : `These fields are for ${openView.name} only, on screen and in exports.`
                    } ${
                        view === 'list'
                            ? 'Reference always shows.'
                            : 'Cards show only Source, Rooms, Balance, Company, Meal plan and the remarks. The order and the other fields are for List view.'
                    }`}
                />
            )}
        </>
    );
}

ReservationsIndex.layout = (
    props: Pick<Props, 'views' | 'openView' | 'filters' | 'sort' | 'groupBy'>,
) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Reservations', href: index() }],
        reservationTabs(
            props.views,
            props.filters,
            props.sort,
            props.groupBy,
            props.openView,
        ),
        props.filters.tab,
    ),
});
