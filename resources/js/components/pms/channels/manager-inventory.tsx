import { Deferred, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    ChevronLeft,
    ChevronRight,
    RefreshCw,
    Search,
    TriangleAlert,
} from 'lucide-react';
import { useDeferredValue, useEffect, useMemo, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { OtaLogo } from '@/components/pms/channels/ota-logo';
import { DatePicker } from '@/components/pms/date-picker';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { DateGrid } from '@/components/pms/grid/date-grid';
import type { GridRow } from '@/components/pms/grid/date-grid';
import { buildDateColumns } from '@/components/pms/grid/date-columns';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { Button } from '@/components/ui/button';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Skeleton } from '@/components/ui/skeleton';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

type Grid = App.Data.Channels.Dashboard.InventoryGridData;
type Check = App.Data.Channels.Dashboard.InventoryCheckData;
type Day = App.Data.Channels.Dashboard.InventoryDayData;
type Room = App.Data.Channels.Dashboard.InventoryRoomData;
type Plan = App.Data.Channels.Dashboard.InventoryPlanData;
type Channel = App.Data.Channels.Dashboard.InventoryChannelData;

type Row = GridRow & { room: Room; plan: Plan | null; channel?: Channel };

/** One restriction the admin grid can show alone. */
type Field =
    | 'rate'
    | 'stopSell'
    | 'closedToArrival'
    | 'closedToDeparture'
    | 'minStay'
    | 'maxStay';

/**
 * What the admin grid shows, as the channel manager's Show menu: everything, free rooms only, rooms and prices, or
 * one restriction.
 */
type View = 'all' | 'availability' | 'rates' | Field;

/** The label column and the narrowest date column, in pixels. */
const LABEL_WIDTH = 240;
const MIN_COLUMN_WIDTH = 80;

/**
 * The date column width that fills the box's width, as the channel manager's grid does, and never under the minimum.
 * The grid scrolls sideways once the dates no longer fit.
 */
function useFillingColumnWidth(enabled: boolean, count: number) {
    const ref = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(MIN_COLUMN_WIDTH);

    useEffect(() => {
        const box = ref.current;

        if (!enabled || box === null || count === 0) {
            return;
        }

        const measure = () =>
            setWidth(
                Math.max(
                    MIN_COLUMN_WIDTH,
                    Math.floor((box.clientWidth - LABEL_WIDTH - 2) / count),
                ),
            );
        const observer = new ResizeObserver(measure);

        measure();
        observer.observe(box);

        return () => observer.disconnect();
    }, [enabled, count]);

    return { ref, width: enabled ? width : MIN_COLUMN_WIDTH };
}

const VIEWS = [
    { value: 'all', label: 'All restrictions', group: 'Show' },
    { value: 'availability', label: 'Only availability', group: 'Show' },
    { value: 'rates', label: 'Rate and availability', group: 'Show' },
    { value: 'rate', label: 'Rate', group: 'One restriction' },
    { value: 'stopSell', label: 'Stop sell', group: 'One restriction' },
    {
        value: 'closedToArrival',
        label: 'Closed to arrival',
        group: 'One restriction',
    },
    {
        value: 'closedToDeparture',
        label: 'Closed to departure',
        group: 'One restriction',
    },
    { value: 'minStay', label: 'Min stay arrival', group: 'One restriction' },
    { value: 'maxStay', label: 'Max stay', group: 'One restriction' },
];

/** Whether the view shows prices, so the channel rows that only carry a price are listed. */
function showsRates(view: View): boolean {
    return view === 'all' || view === 'rates' || view === 'rate';
}

/** One restriction of a date as the grid shows it alone. */
function fieldValue(day: Day, field: Exclude<Field, 'rate'>): string {
    const value = day[field];

    if (typeof value === 'boolean') {
        return value ? 'On' : '—';
    }

    return value > 0 && !(field === 'minStay' && value === 1)
        ? String(value)
        : '—';
}

/** The price a channel gets on a date: the plan's price for the channel's adults. */
function channelRate(day: Day, channel: Channel): string | null {
    return day.rates?.[channel.occupancy] ?? day.rate;
}

/** The text the search box matches against: the room, the plan and the channels of a row. */
function matches(text: string, ...names: (string | undefined)[]): boolean {
    return names.some((name) => name?.toLowerCase().includes(text));
}

const FIELDS: Record<string, string> = {
    available: 'Free rooms',
    rate: 'Price',
    stopSell: 'Stop sell',
    closedToArrival: 'Closed to arrival',
    closedToDeparture: 'Closed to departure',
    minStay: 'Minimum stay',
    maxStay: 'Maximum stay',
};

function shiftDay(date: string, days: number): string {
    const [year, month, day] = date.split('-').map(Number);
    const next = new Date(year, month - 1, day + days);

    return `${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}-${String(next.getDate()).padStart(2, '0')}`;
}

/** The restrictions of a date as short codes, with their names for a screen reader and on hover. */
function codes(day: Day): { code: string; name: string }[] {
    return [
        day.stopSell && { code: 'SS', name: 'Stop sell' },
        day.closedToArrival && { code: 'CTA', name: 'Closed to arrival' },
        day.closedToDeparture && { code: 'CTD', name: 'Closed to departure' },
        day.minStay > 1 && {
            code: `≥${day.minStay}`,
            name: `Minimum stay ${day.minStay} nights`,
        },
        day.maxStay > 0 && {
            code: `≤${day.maxStay}`,
            name: `Maximum stay ${day.maxStay} nights`,
        },
    ].filter((code) => code !== false);
}

/**
 * The view-only inventory grid: free rooms for each room type, and the price and restrictions of each rate plan, as
 * estatell sends them. A mark shows a date the channels have not caught up with. `admin` lays it out as the channel
 * manager's own grid: Show, Rooms and Rates filters in the toolbar, and the dates picked in the grid's corner.
 */
export function ManagerInventory({
    grid,
    check,
    today,
    weekendDays,
    onDateChange,
    actions,
    admin = false,
    editUrl,
}: {
    grid: Grid;
    check?: Check | null;
    today: string;
    weekendDays: number[];
    onDateChange: (from: string) => void;
    actions?: ReactNode;
    admin?: boolean;
    /** Where a rate plan's date is changed: the hotel's rate calendar. Each plan cell links there when given. */
    editUrl?: (planId: number, date: string) => string;
}) {
    const [roomId, setRoomId] = useState('');
    const [planName, setPlanName] = useState('');
    const [view, setView] = useState<View>('all');
    const [channelName, setChannelName] = useState('');
    const [search, setSearch] = useState('');
    const text = useDeferredValue(search.trim().toLowerCase());
    const filling = useFillingColumnWidth(admin, grid.dates.length);
    const channelNames = useMemo(
        () =>
            [
                ...new Set(
                    grid.rooms.flatMap((room) =>
                        room.plans.flatMap((plan) =>
                            plan.channels.map((channel) => channel.name),
                        ),
                    ),
                ),
            ]
                .sort()
                .map((name) => ({
                    value: name,
                    label: name,
                    icon: <OtaLogo name={name} />,
                })),
        [grid.rooms],
    );
    const planNames = useMemo(
        () =>
            [
                ...new Set(
                    grid.rooms.flatMap((room) =>
                        room.plans.map((plan) => plan.name),
                    ),
                ),
            ].map((name) => ({ value: name, label: name })),
        [grid.rooms],
    );
    const columns = useMemo(
        () => buildDateColumns(grid.dates, today, weekendDays),
        [grid.dates, today, weekendDays],
    );
    const index = useMemo(
        () => new Map(grid.dates.map((date, position) => [date, position])),
        [grid.dates],
    );
    const differences = useMemo(() => {
        const cells = new Map<
            string,
            { field: string; theirs: string | null }[]
        >();

        for (const { key, theirs } of check?.differences ?? []) {
            const [room, plan, date, field] = key.split(':');
            const cell = `${room}:${plan}:${date}`;
            cells.set(cell, [...(cells.get(cell) ?? []), { field, theirs }]);
        }

        return cells;
    }, [check]);
    const rows = useMemo<Row[]>(() => {
        const withChannels = admin && showsRates(view);

        return grid.rooms
            .filter((room) => roomId === '' || String(room.id) === roomId)
            .flatMap((room) => {
                const plans = (view === 'availability' ? [] : room.plans)
                    .filter((plan) => planName === '' || plan.name === planName)
                    .map((plan) => ({
                        plan,
                        channels: withChannels
                            ? plan.channels.filter(
                                  (channel) =>
                                      channelName === '' ||
                                      channel.name === channelName,
                              )
                            : [],
                    }))
                    .filter(
                        ({ channels }) =>
                            channelName === '' || channels.length > 0,
                    )
                    .filter(
                        ({ plan, channels }) =>
                            text === '' ||
                            matches(
                                text,
                                room.name,
                                plan.name,
                                ...channels.map((channel) => channel.name),
                            ),
                    );

                if (
                    (channelName !== '' || text !== '') &&
                    plans.length === 0 &&
                    !(
                        text !== '' &&
                        view === 'availability' &&
                        matches(text, room.name)
                    )
                ) {
                    return [];
                }

                return [
                    { key: `room-${room.id}`, kind: 'group', room, plan: null },
                    ...plans.flatMap(({ plan, channels }): Row[] => [
                        {
                            key: `plan-${room.id}-${plan.id}`,
                            kind: 'row',
                            room,
                            plan,
                        },
                        ...channels.map((channel): Row => ({
                            key: `channel-${room.id}-${plan.id}-${channel.connectionId}-${channel.occupancy}`,
                            kind: 'row',
                            room,
                            plan,
                            channel,
                        })),
                    ]),
                ];
            });
    }, [grid.rooms, roomId, planName, channelName, text, view, admin]);

    const mark = (row: Row, date: string) => {
        if (row.channel) {
            return null;
        }

        const found = differences.get(
            `${row.room.id}:${row.plan?.id ?? 0}:${date}`,
        );

        if (!found) {
            return null;
        }

        const text = found
            .map(({ field, theirs }) =>
                theirs === null
                    ? `${FIELDS[field]}: updating`
                    : `${FIELDS[field]}: the Channel Manager has ${theirs}`,
            )
            .join('. ');

        return (
            <span title={text} className="text-warning-text">
                <TriangleAlert aria-hidden className="size-3" />
                <span className="sr-only">{text}</span>
            </span>
        );
    };

    if (grid.rooms.length === 0) {
        return (
            <EmptyState
                title="Nothing is on the Channel Manager yet"
                description="The grid fills in after the room types and rate plans are synced."
            />
        );
    }

    return (
        <div className="flex min-w-0 flex-col gap-3">
            {admin ? (
                <div className="flex flex-wrap items-center gap-2">
                    <EnumSelect
                        options={VIEWS}
                        value={view}
                        onValueChange={(next) => setView(next as View)}
                        aria-label="Show"
                        className="w-48"
                    />
                    <SearchableSelect
                        options={grid.rooms.map((room) => ({
                            value: String(room.id),
                            label: room.name,
                        }))}
                        value={roomId}
                        onValueChange={setRoomId}
                        placeholder="Rooms filter"
                        aria-label="Rooms"
                        className="w-48"
                    />
                    <EnumSelect
                        options={planNames}
                        value={planName}
                        onValueChange={setPlanName}
                        allLabel="Rates filter"
                        aria-label="Rates"
                        className="w-48"
                        disabled={view === 'availability'}
                    />
                    <EnumSelect
                        options={channelNames}
                        value={channelName}
                        onValueChange={setChannelName}
                        allLabel="Channels filter"
                        aria-label="Channels"
                        className="w-48"
                        disabled={!showsRates(view)}
                    />
                    <InputGroup className="w-56">
                        <InputGroupInput
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Search"
                            aria-label="Search room, rate or channel"
                        />
                        <InputGroupAddon>
                            <Search />
                        </InputGroupAddon>
                    </InputGroup>
                    <div className="ms-auto flex flex-wrap items-center gap-2">
                        <Deferred
                            data="check"
                            fallback={<Skeleton className="h-5 w-52" />}
                        >
                            <CheckLine check={check ?? null} />
                        </Deferred>
                        {actions}
                    </div>
                </div>
            ) : (
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label="Earlier dates"
                        disabled={grid.from <= today}
                        onClick={() => onDateChange(shiftDay(grid.from, -14))}
                    >
                        <ChevronLeft />
                    </Button>
                    <div className="w-44">
                        <DatePicker
                            value={grid.from}
                            min={today}
                            onChange={(date) => onDateChange(date || today)}
                        />
                    </div>
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label="Later dates"
                        onClick={() => onDateChange(shiftDay(grid.from, 14))}
                    >
                        <ChevronRight />
                    </Button>
                    <SearchableSelect
                        options={grid.rooms.map((room) => ({
                            value: String(room.id),
                            label: room.name,
                        }))}
                        value={roomId}
                        onValueChange={setRoomId}
                        placeholder="All room types"
                        aria-label="Room type"
                        className="w-52"
                    />
                    <div className="ms-auto flex flex-wrap items-center gap-2">
                        <Deferred
                            data="check"
                            fallback={<Skeleton className="h-5 w-52" />}
                        >
                            <CheckLine check={check ?? null} />
                        </Deferred>
                        {actions}
                    </div>
                </div>
            )}

            <div ref={filling.ref} className="min-w-0">
                <DateGrid
                    aria-label="Inventory on the channels"
                    rows={rows}
                    columns={columns}
                    labelWidth={LABEL_WIDTH}
                    columnWidth={filling.width}
                    rowHeight={44}
                    stickyGroups
                    renderCorner={
                        admin
                            ? () => (
                                  <span className="flex size-full items-center justify-between gap-1 px-1">
                                      <Button
                                          variant="ghost"
                                          size="icon-sm"
                                          aria-label="Earlier dates"
                                          disabled={grid.from <= today}
                                          onClick={() =>
                                              onDateChange(
                                                  shiftDay(grid.from, -14),
                                              )
                                          }
                                      >
                                          <ArrowLeft />
                                      </Button>
                                      <div className="w-36">
                                          <DatePicker
                                              value={grid.from}
                                              min={today}
                                              onChange={(date) =>
                                                  onDateChange(date || today)
                                              }
                                          />
                                      </div>
                                      <Button
                                          variant="ghost"
                                          size="icon-sm"
                                          aria-label="Later dates"
                                          onClick={() =>
                                              onDateChange(
                                                  shiftDay(grid.from, 14),
                                              )
                                          }
                                      >
                                          <ArrowRight />
                                      </Button>
                                  </span>
                              )
                            : undefined
                    }
                    renderLabel={(row) =>
                        row.plan === null ? (
                            <span className="flex w-full min-w-0 items-center justify-between gap-2">
                                <span
                                    className={cn(
                                        'truncate font-medium',
                                        admin && 'text-primary',
                                    )}
                                >
                                    {row.room.name}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    AVL
                                </span>
                            </span>
                        ) : row.channel ? (
                            <span
                                className={cn(
                                    'flex w-full min-w-0 items-center justify-between gap-2 ps-6',
                                    !row.channel.isLive &&
                                        'text-muted-foreground',
                                )}
                            >
                                <span className="flex min-w-0 items-center gap-2 text-sm">
                                    <OtaLogo name={row.channel.name} />
                                    <span className="truncate">
                                        {row.channel.name}
                                        {!row.channel.isLive && ' (not live)'}
                                    </span>
                                </span>
                                <span
                                    className="shrink-0 text-xs text-muted-foreground tabular-nums"
                                    title={`Sold for ${row.channel.occupancy} ${row.channel.occupancy === 1 ? 'adult' : 'adults'}`}
                                >
                                    {row.channel.occupancy} ad
                                </span>
                            </span>
                        ) : (
                            <span className="flex w-full min-w-0 items-center justify-between gap-2 ps-3">
                                <span className="truncate text-sm">
                                    {row.plan.name}
                                </span>
                                <span className="shrink-0 text-xs text-muted-foreground">
                                    RATE
                                </span>
                            </span>
                        )
                    }
                    renderGroupCell={(row, column) => {
                        const free =
                            row.room.available[index.get(column.date) ?? 0];

                        return (
                            <span
                                className={cn(
                                    'flex size-full items-center justify-center gap-1 text-sm font-medium tabular-nums',
                                    free !== null &&
                                        free <= 0 &&
                                        'text-destructive',
                                )}
                            >
                                {free ?? '—'}
                                {mark(row, column.date)}
                            </span>
                        );
                    }}
                    renderCell={(row, column) => {
                        const day = row.plan?.days[index.get(column.date) ?? 0];

                        if (!day) {
                            return null;
                        }

                        if (row.channel) {
                            const rate = channelRate(day, row.channel);

                            return (
                                <span
                                    className={cn(
                                        'flex size-full items-center justify-center text-sm text-muted-foreground tabular-nums',
                                        day.stopSell && 'line-through',
                                    )}
                                >
                                    {rate === null ? '—' : Number(rate)}
                                </span>
                            );
                        }

                        if (
                            view !== 'all' &&
                            view !== 'rates' &&
                            view !== 'rate' &&
                            view !== 'availability'
                        ) {
                            return (
                                <span className="flex size-full items-center justify-center gap-1 text-sm tabular-nums">
                                    {fieldValue(day, view)}
                                    {mark(row, column.date)}
                                </span>
                            );
                        }

                        const list = view === 'all' ? codes(day) : [];
                        const edit = editUrl?.(row.plan!.id, column.date);

                        const content = (
                            <span className="flex size-full flex-col items-center justify-center">
                                <span
                                    className={cn(
                                        'flex items-center gap-1 text-sm tabular-nums',
                                        day.stopSell &&
                                            'text-muted-foreground line-through',
                                    )}
                                >
                                    {day.rate === null ? '—' : Number(day.rate)}
                                    {mark(row, column.date)}
                                </span>
                                {list.length > 0 && (
                                    <span className="flex gap-1 text-xs text-muted-foreground">
                                        {list.map(({ code, name }) => (
                                            <abbr
                                                key={code}
                                                title={name}
                                                className={cn(
                                                    'no-underline',
                                                    code === 'SS' &&
                                                        'font-medium text-destructive',
                                                )}
                                            >
                                                {code}
                                            </abbr>
                                        ))}
                                    </span>
                                )}
                            </span>
                        );

                        return edit ? (
                            <Link
                                href={edit}
                                title="Edit in the rate calendar"
                                className="flex size-full hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                            >
                                {content}
                            </Link>
                        ) : (
                            content
                        );
                    }}
                />
            </div>
            <p className="text-xs text-muted-foreground">
                AVL free rooms · RATE price for a room ·{' '}
                {admin &&
                    'channel rows show the price each channel gets · ad adults · '}
                SS stop sell · CTA closed to arrival · CTD closed to departure ·
                ≥ minimum stay · ≤ maximum stay
            </p>
        </div>
    );
}

/** Whether the channel manager holds the same values, with Check again. */
function CheckLine({ check }: { check: Check | null }) {
    const [loading, setLoading] = useState(false);

    if (check === null) {
        return null;
    }

    const count = check.differences.length;
    const time = new Date(check.checkedAt).toLocaleTimeString('en-GB', {
        hour: '2-digit',
        minute: '2-digit',
    });
    const text = !check.ok
        ? 'Could not check the Channel Manager just now'
        : count === 0
          ? 'Matches the Channel Manager'
          : `${count} ${count === 1 ? 'value' : 'values'} ${check.differences[0].theirs === null ? 'still updating' : 'different on the Channel Manager'}`;

    return (
        <>
            <span
                className={cn(
                    'text-sm text-muted-foreground',
                    (count > 0 || !check.ok) && 'text-warning-text',
                )}
            >
                {text} · checked {time}
            </span>
            <Button
                variant="outline"
                size="sm"
                disabled={loading}
                focusableWhenDisabled
                onClick={() =>
                    router.reload({
                        only: ['grid', 'check'],
                        onStart: () => setLoading(true),
                        onFinish: () => setLoading(false),
                    })
                }
            >
                {loading ? (
                    <Spinner data-icon="inline-start" />
                ) : (
                    <RefreshCw data-icon="inline-start" />
                )}
                Check again
            </Button>
        </>
    );
}
