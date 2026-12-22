import { Head, router } from '@inertiajs/react';
import { History } from 'lucide-react';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import { adminMarketTabs } from '@/components/pms/market-calendar/admin-market-tabs';
import { PageHeader } from '@/components/pms/page-header';
import { toPaginationData } from '@/components/pms/pagination-footer';
import { StatusBadge } from '@/components/pms/status-badge';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import { dashboard } from '@/routes/admin';
import { history, index } from '@/routes/admin/market-calendar';

type Row = App.Data.Rates.MarketHistoryRowData;
type Filters = { search: string; kept_by: string };

const actions = {
    created: { value: 'created', label: 'Added', tone: 'success' },
    updated: { value: 'updated', label: 'Changed', tone: 'info' },
    deleted: { value: 'deleted', label: 'Deleted', tone: 'danger' },
    shown: { value: 'shown', label: 'Shown', tone: 'neutral' },
    hidden: { value: 'hidden', label: 'Hidden', tone: 'neutral' },
} as const;

const keptByOptions = [
    { value: 'estatell', label: 'Kept by Estatell' },
    { value: 'hotels', label: 'Kept by hotels' },
];

const column = dataTableColumns<Row>();
const columns = [
    column.accessor('createdAt', {
        header: 'Time',
        enableSorting: false,
        cell: (info) => (
            <time dateTime={info.getValue()} className="tabular-nums">
                {new Date(info.getValue()).toLocaleString('en-GB', {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit',
                })}
            </time>
        ),
    }),
    column.accessor('action', {
        header: 'Action',
        enableSorting: false,
        cell: (info) => (
            <StatusBadge
                status={actions[info.getValue() as keyof typeof actions]}
            />
        ),
    }),
    column.accessor('name', {
        header: 'What',
        enableSorting: false,
        cell: (info) => {
            const { isCalendar, action, details } = info.row.original;

            return (
                <div className="flex flex-col gap-1 whitespace-normal">
                    <span className="font-medium">
                        {info.getValue()}
                        {isCalendar && (
                            <span className="font-normal text-muted-foreground">
                                {' '}
                                (calendar)
                            </span>
                        )}
                    </span>
                    <ul className="flex flex-col gap-0.5 text-xs text-muted-foreground">
                        {details.map((detail) => (
                            <li key={detail.label}>
                                {detail.label}:{' '}
                                {detail.from !== null && (
                                    <>
                                        <del>
                                            <span className="sr-only">
                                                from{' '}
                                            </span>
                                            {detail.from}
                                        </del>{' '}
                                        <span className="sr-only">to </span>
                                    </>
                                )}
                                <span className="text-foreground">
                                    {detail.to}
                                </span>
                            </li>
                        ))}
                        {action === 'updated' && details.length === 0 && (
                            <li>Saved with no changes</li>
                        )}
                    </ul>
                </div>
            );
        },
    }),
    column.accessor('causerName', {
        header: 'Who',
        enableSorting: false,
        cell: (info) => (
            <div className="flex flex-col gap-0.5 whitespace-normal">
                <span className="font-medium">{info.getValue()}</span>
                {info.row.original.causerEmail && (
                    <span className="text-xs break-all text-muted-foreground">
                        {info.row.original.causerEmail}
                    </span>
                )}
            </div>
        ),
    }),
    column.accessor('property', {
        header: 'Seen by',
        enableSorting: false,
        cell: (info) => (
            <div className="flex flex-col gap-0.5 whitespace-normal">
                <span>{info.getValue() ?? 'All hotels'}</span>
                {info.row.original.propertyCode && (
                    <span className="text-xs text-muted-foreground">
                        {info.row.original.propertyCode}
                    </span>
                )}
            </div>
        ),
    }),
];

export default function MarketCalendarHistory({
    entries,
    filters,
}: {
    entries: Illuminate.LengthAwarePaginator<number, Row>;
    filters: Filters;
}) {
    const hasFilters = Object.values(filters).some((value) => value !== '');
    const visit = (changes: Partial<Filters>) => {
        const filter = Object.fromEntries(
            Object.entries({ ...filters, ...changes }).filter(
                ([, value]) => value !== '',
            ),
        );

        router.get(
            history.url({
                query: Object.keys(filter).length ? { filter } : {},
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="flex flex-1 flex-col pt-4">
            <Head title="History of holidays and events" />
            <TabLinks
                tabs={adminMarketTabs}
                activeTab="history"
                panelWidth="full"
                className="[&>:has([role=tablist])]:px-4"
            >
                <div className="flex flex-1 flex-col gap-4 p-4">
                    <PageHeader
                        title="History"
                        description="Who added, changed or deleted calendars and dates, here and at each hotel."
                    />
                    <FilterBar
                        search={filters.search}
                        onSearchChange={(search) => visit({ search })}
                        searchPlaceholder="Search event, person or hotel"
                    >
                        <EnumSelect
                            aria-label="Calendars"
                            className="w-44"
                            allLabel="All calendars"
                            options={keptByOptions}
                            value={filters.kept_by}
                            onValueChange={(kept_by) => visit({ kept_by })}
                        />
                    </FilterBar>
                    <DataTable
                        columns={columns}
                        data={entries.data}
                        getRowId={(row) => String(row.id)}
                        sort=""
                        onSortChange={() => undefined}
                        pagination={toPaginationData(entries.meta)}
                        columnMinWidth={{
                            causerName: 'min-w-44',
                            property: 'min-w-40',
                            name: 'min-w-64',
                        }}
                        empty={
                            <EmptyState
                                icon={History}
                                title={
                                    hasFilters
                                        ? 'No changes match these filters'
                                        : 'No changes yet'
                                }
                                description={
                                    hasFilters
                                        ? undefined
                                        : 'Dates from the automatic updates are not listed here.'
                                }
                            />
                        }
                    />
                </div>
            </TabLinks>
        </div>
    );
}

MarketCalendarHistory.layout = {
    breadcrumbs: withTabCrumb(
        [
            { title: 'Admin', href: dashboard() },
            { title: 'Holidays and events', href: index() },
        ],
        adminMarketTabs,
        'history',
    ),
};
