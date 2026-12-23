import { Link, router } from '@inertiajs/react';
import {
    CalendarRange,
    ChevronLeft,
    ChevronRight,
    Ellipsis,
    MapPin,
    Pencil,
    Plus,
    RefreshCw,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import { MarketCalendarCard } from '@/components/pms/market-calendar/market-calendar-card';
import { MarketCalendarDialog } from '@/components/pms/market-calendar/market-calendar-dialog';
import { MarketDateDemo } from '@/components/pms/market-calendar/market-date-demo';
import { MarketDateSheet } from '@/components/pms/market-calendar/market-date-sheet';
import {
    dayText,
    dayTile,
    monthHeading,
    statesText,
} from '@/components/pms/market-date-text';
import { MarketDeleteDialog } from '@/components/pms/market-calendar/market-delete-dialog';
import type { MarketRoutes } from '@/components/pms/market-calendar/market-routes';
import type { MultiComboboxOption } from '@/components/pms/multi-combobox';
import { PageHeader } from '@/components/pms/page-header';
import { toPaginationData } from '@/components/pms/pagination-footer';
import {
    Alert,
    AlertAction,
    AlertDescription,
    AlertTitle,
} from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { profile } from '@/routes/settings';

type MarketCalendar = App.Data.Rates.MarketCalendarData;
type MarketDate = App.Data.Rates.MarketDateData;
type Filters = {
    search: string;
    calendar: string;
    state: string;
    show: string;
};

/** What the server sends to both pages (`MarketDateDirectory::props`). */
export type MarketCalendarProps = {
    calendars: MarketCalendar[];
    dates: Illuminate.LengthAwarePaginator<number, MarketDate>;
    year: number;
    filters: Filters;
    sort: string;
    stateOptions: MultiComboboxOption[];
};

/** The state the dates of a property are matched on. The admin page has none. */
export type HotelStateProps = {
    hotelState?: string | null;
    needsState?: boolean;
    canSetState?: boolean;
};

type Overlay =
    | { kind: 'calendar'; calendar: MarketCalendar | null }
    | { kind: 'date'; date: MarketDate | null }
    | { kind: 'delete-calendar'; calendar: MarketCalendar }
    | { kind: 'delete-date'; date: MarketDate };

const noFilters: Filters = { search: '', calendar: '', state: '', show: '' };

const showOptions = [
    { value: 'upcoming', label: 'Upcoming' },
    { value: 'may_change', label: 'May change' },
];

const column = dataTableColumns<MarketDate>();

/**
 * The holidays and events of one year, under a card for each calendar. The cards hold settings, the filter bar filters.
 * Admins keep the shared calendars; a property sees those that count for it and keeps its own.
 */
export function MarketCalendarView({
    calendars,
    dates,
    year,
    filters,
    sort,
    stateOptions,
    routes,
    forProperty = false,
    canManage = true,
    hotelState = null,
    needsState = false,
    canSetState = false,
}: MarketCalendarProps &
    HotelStateProps & {
        routes: MarketRoutes;
        forProperty?: boolean;
        canManage?: boolean;
    }) {
    const [overlay, setOverlay] = useState<Overlay | null>(null);
    const [syncing, setSyncing] = useState(false);
    const close = () => setOverlay(null);
    const takesDates = calendars.filter(
        (calendar) => canManage && calendar.takesDates,
    );
    const firstCalendar =
        takesDates.find(
            (calendar) => String(calendar.id) === filters.calendar,
        ) ?? (takesDates.length === 1 ? takesDates[0] : undefined);
    const allStates = stateOptions.map((option) => option.value);
    const hasFilters = Object.values(filters).some((value) => value !== '');

    const syncHolidays = (url: string) =>
        router.post(
            url,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSyncing(true),
                onFinish: () => setSyncing(false),
            },
        );

    const addDate = () => setOverlay({ kind: 'date', date: null });

    /** Opens the first page with the changes. Without filters and in the usual order, the URL holds only the year. */
    const visit = (
        changes: Partial<Filters & { sort: string; year: number }>,
    ) => {
        const {
            sort: nextSort,
            year: nextYear,
            ...next
        } = {
            ...filters,
            sort,
            year,
            ...changes,
        };
        const filter = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value !== ''),
        );

        router.get(
            routes.index({
                year: nextYear,
                ...(Object.keys(filter).length ? { filter } : {}),
                ...(nextSort === 'starts_on' ? {} : { sort: nextSort }),
            }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns = [
        column.accessor('startsOn', {
            id: 'starts_on',
            header: 'Date',
            cell: (info) => {
                const tile = dayTile(info.getValue());

                return (
                    <div className="flex items-center gap-3">
                        <span className="flex size-11 shrink-0 flex-col items-center justify-center rounded-lg bg-muted leading-tight">
                            <span className="font-semibold tabular-nums">
                                {tile.day}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {tile.month}
                            </span>
                        </span>
                        <span className="whitespace-normal text-muted-foreground">
                            {dayText(info.row.original)}
                        </span>
                    </div>
                );
            },
        }),
        column.accessor('name', {
            header: 'Holiday or event',
            enableSorting: false,
            cell: (info) => (
                <div className="flex flex-col gap-0.5 whitespace-normal">
                    <span className="flex flex-wrap items-center gap-2 font-medium">
                        {info.getValue()}
                        {info.row.original.mayChange && (
                            <Badge variant="secondary">May change</Badge>
                        )}
                    </span>
                    <span className="text-xs text-muted-foreground">
                        {info.row.original.calendar}
                    </span>
                </div>
            ),
        }),
        column.accessor('states', {
            header: 'Where',
            enableSorting: false,
            cell: (info) => {
                const states = info.getValue();

                return (
                    <div className="flex flex-col gap-0.5 whitespace-normal">
                        {info.row.original.city && (
                            <span>{info.row.original.city}</span>
                        )}
                        {hotelState && states.includes(hotelState) && (
                            <span className="flex items-center gap-1.5">
                                <MapPin
                                    aria-hidden
                                    className="size-3.5 shrink-0"
                                />
                                {hotelState}
                            </span>
                        )}
                        {!(states.length === 1 && states[0] === hotelState) && (
                            <span className="text-muted-foreground">
                                {info.row.original.ownedByProperty
                                    ? 'Only your property'
                                    : statesText(states, allStates)}
                            </span>
                        )}
                    </div>
                );
            },
        }),
        column.display({
            id: 'actions',
            header: () => <span className="sr-only">Actions</span>,
            cell: (info) => {
                const date = info.row.original;

                return canManage &&
                    !date.source &&
                    date.ownedByProperty === forProperty ? (
                    <DropdownMenu>
                        <DropdownMenuTrigger
                            render={
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    aria-label={`Actions for ${date.name}`}
                                />
                            }
                        >
                            <Ellipsis />
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                onClick={() =>
                                    setOverlay({ kind: 'date', date })
                                }
                            >
                                <Pencil />
                                Edit
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                variant="destructive"
                                onClick={() =>
                                    setOverlay({ kind: 'delete-date', date })
                                }
                            >
                                <Trash2 />
                                Delete
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                ) : null;
            },
        }),
    ];

    const months = dates.data.map((date) => monthHeading(date.startsOn));
    const monthRows = Object.fromEntries(
        dates.data.flatMap((date, position) =>
            months[position] === months[position - 1]
                ? []
                : [[String(date.id), { before: months[position] }]],
        ),
    );

    return (
        <>
            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Holidays and events"
                    badge={
                        canManage && (
                            <MarketDateDemo
                                forProperty={forProperty}
                                onTry={addDate}
                            />
                        )
                    }
                    description={
                        forProperty
                            ? 'Dates that move demand. The dates you add are seen only by your property.'
                            : 'Dates that move demand. Hotels see them on their rate calendar.'
                    }
                    actions={
                        canManage && (
                            <div className="flex flex-wrap gap-2">
                                {routes.sync && (
                                    <Button
                                        variant="outline"
                                        disabled={syncing}
                                        onClick={() =>
                                            routes.sync &&
                                            syncHolidays(routes.sync())
                                        }
                                    >
                                        {syncing ? (
                                            <Spinner data-icon="inline-start" />
                                        ) : (
                                            <RefreshCw data-icon="inline-start" />
                                        )}
                                        Sync holidays
                                    </Button>
                                )}
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        setOverlay({
                                            kind: 'calendar',
                                            calendar: null,
                                        })
                                    }
                                >
                                    Add calendar
                                </Button>
                                <Button onClick={addDate}>
                                    <Plus data-icon="inline-start" />
                                    Add date
                                </Button>
                            </div>
                        )
                    }
                />

                {(hotelState || needsState) && (
                    <Alert
                        className={
                            hotelState
                                ? 'border-info/30 bg-info/5 *:[svg]:text-info'
                                : 'border-warning/40 bg-warning/10 *:[svg]:text-warning'
                        }
                    >
                        <MapPin />
                        <AlertTitle>
                            {hotelState
                                ? `Showing holidays for ${hotelState}`
                                : 'State holidays are missing'}
                        </AlertTitle>
                        <AlertDescription>
                            {hotelState
                                ? "Detected automatically from the state in your property's address. Holidays only for other states are not listed."
                                : canSetState
                                  ? "Choose your property's state from the list in Settings to see its public and school holidays."
                                  : "Ask someone who manages Settings to choose your property's state."}
                        </AlertDescription>
                        {canSetState && (
                            <AlertAction>
                                <Link
                                    href={profile()}
                                    className={buttonVariants({
                                        variant: 'outline',
                                        size: 'sm',
                                    })}
                                >
                                    {hotelState
                                        ? 'Change state'
                                        : 'Choose state'}
                                </Link>
                            </AlertAction>
                        )}
                    </Alert>
                )}

                <section
                    aria-label="Calendars"
                    className="grid grid-cols-2 gap-3 lg:grid-cols-3 2xl:grid-cols-5"
                >
                    {calendars.map((calendar) => (
                        <MarketCalendarCard
                            key={calendar.id}
                            calendar={calendar}
                            forProperty={forProperty}
                            canEdit={
                                canManage &&
                                calendar.ownedByProperty === forProperty
                            }
                            onShow={
                                canManage && !calendar.ownedByProperty
                                    ? routes.showCalendar
                                    : undefined
                            }
                            onEdit={() =>
                                setOverlay({ kind: 'calendar', calendar })
                            }
                            onDelete={() =>
                                setOverlay({
                                    kind: 'delete-calendar',
                                    calendar,
                                })
                            }
                        />
                    ))}
                </section>

                <div className="flex flex-col gap-3">
                    <FilterBar
                        search={filters.search}
                        onSearchChange={(search) => visit({ search })}
                        searchPlaceholder={
                            forProperty
                                ? 'Search name or city'
                                : 'Search name, city or state'
                        }
                        leading={
                            <div className="flex items-center gap-1">
                                <Button
                                    variant="outline"
                                    size="icon"
                                    aria-label="Previous year"
                                    onClick={() => visit({ year: year - 1 })}
                                >
                                    <ChevronLeft />
                                </Button>
                                <h2 className="w-14 text-center font-medium tabular-nums">
                                    {year}
                                </h2>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    aria-label="Next year"
                                    onClick={() => visit({ year: year + 1 })}
                                >
                                    <ChevronRight />
                                </Button>
                            </div>
                        }
                    >
                        <EnumSelect
                            aria-label="Calendar"
                            className="w-56"
                            allLabel="All calendars"
                            options={calendars.map((calendar) => ({
                                value: String(calendar.id),
                                label: calendar.name,
                                description: calendar.shown
                                    ? undefined
                                    : 'Hidden from your rate calendar',
                            }))}
                            value={filters.calendar}
                            onValueChange={(calendar) => visit({ calendar })}
                        />
                        {!forProperty && (
                            <EnumSelect
                                aria-label="State"
                                className="w-44"
                                allLabel="All states"
                                options={stateOptions}
                                value={filters.state}
                                onValueChange={(state) => visit({ state })}
                            />
                        )}
                        <EnumSelect
                            aria-label="Show"
                            className="w-36"
                            allLabel="All dates"
                            options={showOptions}
                            value={filters.show}
                            onValueChange={(show) => visit({ show })}
                        />
                        {hasFilters && (
                            <Button
                                variant="ghost"
                                onClick={() => visit(noFilters)}
                            >
                                Clear filters
                            </Button>
                        )}
                    </FilterBar>

                    <DataTable
                        columns={columns}
                        data={dates.data}
                        getRowId={(date) => String(date.id)}
                        sort={sort}
                        onSortChange={(next) => visit({ sort: next })}
                        pagination={toPaginationData(dates.meta)}
                        rowDecorations={monthRows}
                        columnAlign={{ actions: 'right' }}
                        columnMinWidth={{
                            starts_on: 'min-w-48',
                            name: 'min-w-56',
                            states: 'min-w-56',
                        }}
                        empty={
                            <EmptyState
                                icon={CalendarRange}
                                title={
                                    hasFilters
                                        ? `No dates in ${year} match these filters`
                                        : `No dates in ${year}`
                                }
                                description={
                                    hasFilters
                                        ? undefined
                                        : canManage
                                          ? 'Add a date, or pick another year.'
                                          : 'Pick another year.'
                                }
                                action={
                                    hasFilters ? (
                                        <Button
                                            variant="outline"
                                            onClick={() => visit(noFilters)}
                                        >
                                            Clear filters
                                        </Button>
                                    ) : undefined
                                }
                            />
                        }
                    />
                </div>
            </div>

            {overlay?.kind === 'calendar' && (
                <MarketCalendarDialog
                    calendar={overlay.calendar}
                    routes={routes}
                    forProperty={forProperty}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'date' && (
                <MarketDateSheet
                    date={overlay.date}
                    calendars={takesDates}
                    calendarId={firstCalendar ? String(firstCalendar.id) : ''}
                    routes={routes}
                    forProperty={forProperty}
                    stateOptions={stateOptions}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'delete-calendar' && (
                <MarketDeleteDialog
                    name={overlay.calendar.name}
                    description={
                        forProperty
                            ? 'Its dates in every year are deleted too. This cannot be undone.'
                            : 'Its dates in every year are deleted too, and hotels stop seeing them. This cannot be undone.'
                    }
                    form={routes.destroyCalendar(overlay.calendar.id)}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'delete-date' && (
                <MarketDeleteDialog
                    name={overlay.date.name}
                    description={
                        forProperty
                            ? 'It leaves your rate calendar. This cannot be undone.'
                            : 'Hotels stop seeing it on their rate calendar. This cannot be undone.'
                    }
                    form={routes.destroyDate(overlay.date.id)}
                    onClose={close}
                />
            )}
        </>
    );
}
