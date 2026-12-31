import {
    Ban,
    ChevronDown,
    ChevronRight,
    Link2,
    Pencil,
    TrendingDown,
    TrendingUp,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import type { Ref } from 'react';
import { buildDateColumns } from '@/components/pms/grid/date-columns';
import { DateGrid } from '@/components/pms/grid/date-grid';
import type { DateGridHandle } from '@/components/pms/grid/date-grid';
import { labelWidthOn } from '@/components/pms/grid/label-width';
import { Progress } from '@/components/ui/progress';
import { useScreenSize } from '@/hooks/use-screen-size';
import { cn } from '@/lib/utils';
import { InclusionsPopover } from './inclusions-popover';
import {
    MarketDateBars,
    MarketDateLabel,
    MARKET_ROW_HEIGHT,
} from './market-date-bars';
import { applyPending, pendingKey } from './pending-changes';
import type { PendingChange, PendingChanges } from './pending-changes';
import { RateCellSheet } from './rate-cell-sheet';
import type { EditingCell } from './rate-cell-sheet';
import {
    buildRows,
    cellFlags,
    fitMarkers,
    guestNote,
    guestPricesText,
    formatAmount,
    indexAvailability,
    indexCells,
    layoutMarketDates,
    nightsLabel,
    occupancyOn,
    planNote,
    stayLimit,
    toggleCollapsed,
} from './calendar-model';
import type { CalendarFilters, CalendarRow } from './calendar-model';
import { useRatePick } from './use-rate-pick';
import type { PickedRates } from './use-rate-pick';

type Cell = App.Data.Rates.RateCalendarCellData;
/**
 * The heights of the grid's rows. Under `lg` they are shorter, so more rates fit: a price still has room for its
 * restrictions under it, and the occupancy bars and counts hide.
 */
const HEIGHTS = {
    desktop: { rowHeight: 48, groupHeight: 56, footerHeight: 64 },
    narrow: { rowHeight: 40, groupHeight: 40, footerHeight: 28 },
} as const;

type Availability = App.Data.Rates.RateCalendarAvailabilityData;

/** A small bar with a track that shows on the grid's muted backgrounds, where the default muted track vanishes. */
const BAR_CLASS =
    'w-10 gap-0 max-lg:hidden [&_[data-slot=progress-track]]:h-1.5 [&_[data-slot=progress-track]]:bg-foreground/15';

const FLAG_LABELS = {
    'stop-sell': 'Stop sell',
    'closed-arrival': 'Closed to arrival',
    'closed-departure': 'Closed to departure',
} as const;

export function cellTitle(
    cell: Cell,
    derived: boolean,
    stayNights: number | null = null,
): string {
    const hours = cell.hours ?? [];
    const guestPrices = guestPricesText(cell);
    const parts = [
        hours.length > 0
            ? `from ${formatAmount(cell.amount)} (${hours.map((price) => `${price.hours}h ${formatAmount(price.amount)}`).join(', ')})`
            : cell.amount === null
              ? null
              : `${guestPrices ?? formatAmount(cell.dynamicAmount ?? cell.amount)}${derived ? ' (follows parent)' : ''}${stayNights === null ? '' : `${guestPrices === null ? '' : ','} for ${nightsLabel(stayNights)}`}`,
        cell.dynamicAmount
            ? `dynamic rate, ${formatAmount(cell.amount)} is the saved rate`
            : null,
        cell.arrivalNotAllowed ? 'No arrival on this day' : null,
        ...cellFlags(cell).map((flag) => FLAG_LABELS[flag]),
        stayLimit(cell),
    ];

    return parts.filter(Boolean).join(', ');
}

/** Marks a price the occupancy raised or lowered. */
function DynamicIcon({ raised }: { raised: boolean }) {
    const Icon = raised ? TrendingUp : TrendingDown;

    return <Icon className="size-3 text-info" />;
}

export function RateCell({
    cell,
    derived,
    stayNights,
    staged,
    width = 88,
}: {
    cell: Cell | undefined;
    derived: boolean;
    /** Whether the cell shows an edit that is not saved yet. */
    staged: boolean;
    /** The fixed length of a package stay. The price on a package cell is for the whole stay. */
    stayNights: number | null;
    /** The width of a night in pixels, to fit the restrictions. The grid's default without it. */
    width?: number;
}) {
    if (!cell) {
        return null;
    }

    const { shown, hidden } = fitMarkers(cell, width);
    // There is room for one line under the price, so the restrictions take it. The hover text has both.
    const guests = shown.length === 0 ? guestNote(cell) : null;

    return (
        <div
            title={cellTitle(cell, derived, stayNights)}
            className={cn(
                'relative flex h-full flex-col items-center justify-center text-xs whitespace-nowrap tabular-nums lg:gap-0.5',
                cell.stopSell && 'bg-destructive/10',
                staged && 'bg-info/10 ring-1 ring-info ring-inset',
            )}
        >
            {staged && (
                <span
                    aria-hidden
                    className="absolute top-1 right-1 size-1.5 rounded-full bg-info"
                />
            )}
            <span className="sr-only">
                {cellTitle(cell, derived, stayNights)}
            </span>
            {cell.amount !== null && (
                <span
                    aria-hidden
                    className={cn(
                        'flex items-center gap-1 text-sm font-medium',
                        (cell.stopSell || cell.arrivalNotAllowed) &&
                            'text-grid-muted-foreground',
                        cell.stopSell && 'line-through',
                        derived && 'italic',
                    )}
                >
                    {derived && <Link2 className="size-3 text-info" />}
                    {(cell.hours ?? []).length > 0 && (
                        <span className="text-xs font-normal text-grid-muted-foreground">
                            from
                        </span>
                    )}
                    {cell.dynamicAmount && (
                        <DynamicIcon
                            raised={
                                Number(cell.dynamicAmount) > Number(cell.amount)
                            }
                        />
                    )}
                    {formatAmount(cell.dynamicAmount ?? cell.amount)}
                    {stayNights !== null && (
                        <span className="text-xs font-normal text-grid-muted-foreground">
                            /{stayNights}N
                        </span>
                    )}
                </span>
            )}
            {guests !== null && (
                <span aria-hidden className="text-grid-muted-foreground">
                    {guests}
                </span>
            )}
            {shown.length > 0 && (
                <span
                    aria-hidden
                    className="flex items-center gap-0.5 text-grid-muted-foreground"
                >
                    {shown.map((marker) =>
                        marker.key === 'stop-sell' ? (
                            <Ban
                                key={marker.key}
                                className="size-3 text-destructive"
                            />
                        ) : (
                            <span
                                key={marker.key}
                                className={cn(
                                    (marker.key === 'closed-arrival' ||
                                        marker.key === 'closed-departure') &&
                                        'rounded-sm bg-warning px-1 text-warning-foreground',
                                )}
                            >
                                {marker.text}
                            </span>
                        ),
                    )}
                    {hidden > 0 && <span>+{hidden}</span>}
                </span>
            )}
        </div>
    );
}

/**
 * The units of a room type on a date: how many are open and how many are sold. A date with nothing open shows in
 * the warning tone.
 */
function AvailabilityCell({ night }: { night: Availability | undefined }) {
    if (!night) {
        return null;
    }

    return (
        <div
            title={`${night.open} open, ${night.sold} sold, ${night.units} units`}
            className="flex h-full flex-col items-center justify-center text-xs tabular-nums lg:gap-0.5"
        >
            <Progress
                value={night.units === 0 ? 0 : (night.sold / night.units) * 100}
                aria-label={`${night.sold} of ${night.units} units sold`}
                className={BAR_CLASS}
            />
            <span
                className={cn(
                    'font-medium',
                    night.open === 0 ? 'text-warning' : 'text-foreground',
                )}
            >
                {night.open} open
            </span>
            <span className="text-grid-muted-foreground">
                {night.sold} sold
            </span>
        </div>
    );
}

/**
 * A range of daily rates: a heading for each room type and a row for each plan that sells it. A plan that
 * follows another shows the calculated price with a link marker.
 */
export function RateCalendarGrid({
    gridRef,
    roomTypes,
    dates,
    marketDates,
    today,
    weekendDays,
    filters,
    canManage,
    canManageInclusions,
    currency,
    pending,
    onStage,
    onPickRange,
}: {
    gridRef: Ref<DateGridHandle>;
    roomTypes: App.Data.Rates.RateCalendarRoomTypeData[];
    dates: string[];
    /** The holidays and events in the range. */
    marketDates: App.Data.Rates.MarketDateData[];
    today: string;
    /** ISO weekdays whose nights are weekend nights, from the property settings. */
    weekendDays: number[];
    filters: CalendarFilters;
    /** Whether a click on a cell opens the date editor. */
    canManage: boolean;
    /** Whether the inclusions popover links to the plan's Inclusions tab. */
    canManageInclusions: boolean;
    currency: string;
    /** The edits staged and not saved yet. The cells show them. */
    pending: PendingChanges;
    onStage: (change: PendingChange) => void;
    /** Several nights or plans, picked by dragging over the prices. */
    onPickRange: (picked: PickedRates) => void;
}) {
    const columns = useMemo(
        () => buildDateColumns(dates, today, weekendDays),
        [dates, today, weekendDays],
    );
    const marketSegments = useMemo(
        () => layoutMarketDates(marketDates, dates),
        [marketDates, dates],
    );
    const [collapsedIds, setCollapsedIds] = useState<ReadonlySet<number>>(
        new Set(),
    );
    const [editing, setEditing] = useState<EditingCell | null>(null);
    const screen = useScreenSize();
    const nightWidth = screen === 'desktop' ? 88 : 72;
    const rows = useMemo(
        () => buildRows(roomTypes, filters, collapsedIds),
        [roomTypes, filters, collapsedIds],
    );
    const heights = HEIGHTS[screen === 'desktop' ? 'desktop' : 'narrow'];
    const pick = useRatePick({
        rows,
        dates,
        today,
        rowHeight: heights.rowHeight,
        columnWidth: nightWidth,
        onPick: onPickRange,
    });
    const shownRoomTypes = useMemo(
        () =>
            filters.roomTypeId === ''
                ? roomTypes
                : roomTypes.filter(
                      (roomType) => String(roomType.id) === filters.roomTypeId,
                  ),
        [roomTypes, filters.roomTypeId],
    );
    const availabilityByType = useMemo(
        () =>
            new Map(
                roomTypes.map((roomType) => [
                    roomType.id,
                    indexAvailability(roomType),
                ]),
            ),
        [roomTypes],
    );
    const cellsByPlan = useMemo(() => {
        const index = new Map<string, Map<string, Cell>>();

        roomTypes.forEach((roomType) =>
            roomType.plans.forEach((plan) =>
                index.set(`${roomType.id}-${plan.id}`, indexCells(plan)),
            ),
        );

        return index;
    }, [roomTypes]);

    return (
        <>
            <DateGrid<CalendarRow>
                ref={gridRef}
                aria-label="Rate calendar"
                className="rounded-none border-x-0"
                labelWidth={labelWidthOn(screen, 288)}
                columnWidth={nightWidth}
                pinKey="rate-calendar"
                fill
                {...heights}
                rows={rows}
                columns={columns}
                renderLabel={(row) =>
                    row.kind === 'group' ? (
                        <button
                            type="button"
                            aria-expanded={!row.collapsed}
                            title={row.collapsed ? 'Expand' : 'Collapse'}
                            className="flex w-full min-w-0 items-center gap-2 rounded-md text-left outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                            onClick={() =>
                                setCollapsedIds((current) =>
                                    toggleCollapsed(current, row.roomType.id),
                                )
                            }
                        >
                            {row.collapsed ? (
                                <ChevronRight
                                    aria-hidden
                                    className="size-4 shrink-0"
                                />
                            ) : (
                                <ChevronDown
                                    aria-hidden
                                    className="size-4 shrink-0"
                                />
                            )}
                            <span className="text-sm font-semibold max-md:line-clamp-2 max-md:text-xs max-md:leading-tight md:truncate">
                                {row.roomType.name}
                            </span>
                            {row.collapsed && (
                                <span className="ml-auto shrink-0 text-xs text-grid-muted-foreground max-md:hidden">
                                    {row.planCount}{' '}
                                    {row.planCount === 1 ? 'plan' : 'plans'}
                                </span>
                            )}
                        </button>
                    ) : (
                        <span className="flex min-w-0 flex-col">
                            <span className="flex min-w-0 items-center gap-1">
                                <span className="text-sm max-md:line-clamp-2 max-md:text-xs max-md:leading-tight md:truncate">
                                    {row.plan.name}
                                </span>
                                <InclusionsPopover
                                    plan={row.plan}
                                    canManage={canManageInclusions}
                                />
                            </span>
                            {planNote(row.plan) && (
                                <span
                                    title={planNote(row.plan) ?? undefined}
                                    className="truncate text-xs text-grid-muted-foreground max-md:hidden"
                                >
                                    {planNote(row.plan)}
                                </span>
                            )}
                        </span>
                    )
                }
                renderGroupCell={(row, column) =>
                    row.kind === 'group' ? (
                        <AvailabilityCell
                            night={availabilityByType
                                .get(row.roomType.id)
                                ?.get(column.date)}
                        />
                    ) : null
                }
                pinnedSurface="cell"
                pinnedHeight={MARKET_ROW_HEIGHT}
                renderPinnedLabel={() => <MarketDateLabel />}
                renderPinnedOverlay={
                    marketSegments.length === 0
                        ? undefined
                        : (position) => (
                              <MarketDateBars
                                  segments={marketSegments}
                                  {...position}
                              />
                          )
                }
                renderFooterLabel={() => (
                    <span className="text-xs font-semibold tracking-wide text-grid-header-foreground uppercase">
                        Occupancy<span className="max-md:hidden"> rate</span>
                    </span>
                )}
                renderFooterCell={(column) => {
                    const day = occupancyOn(shownRoomTypes, column.date);

                    return (
                        <div
                            title={`${day.sold} of ${day.units} sellable units sold`}
                            className="flex h-full flex-col items-center justify-center gap-0.5 text-xs tabular-nums lg:pb-2"
                        >
                            <Progress
                                value={day.percent}
                                aria-label={`Occupancy ${day.percent}%`}
                                className={BAR_CLASS}
                            />
                            <span className="text-sm font-semibold">
                                {day.percent}%
                            </span>
                            <span className="text-grid-muted-foreground max-lg:hidden">
                                {day.sold}/{day.units}
                            </span>
                        </div>
                    );
                }}
                renderCell={(row, column) => {
                    if (row.kind !== 'row') {
                        return null;
                    }

                    const cell = cellsByPlan
                        .get(`${row.roomType.id}-${row.plan.id}`)
                        ?.get(column.date);
                    const target = {
                        ratePlanId: row.plan.id,
                        pricingBasis: row.plan.pricingBasis,
                        roomTypeId: row.roomType.id,
                        date: column.date,
                        isoWeekday: column.isoWeekday,
                    };
                    const stagedChange = pending.get(pendingKey(target));
                    const shown = applyPending(cell, stagedChange);
                    const content = (
                        <RateCell
                            cell={shown}
                            staged={stagedChange !== undefined}
                            width={nightWidth}
                            derived={row.plan.derived}
                            stayNights={
                                row.plan.pricingBasis === 'package'
                                    ? row.plan.fixedNights
                                    : null
                            }
                        />
                    );

                    if (!canManage) {
                        return content;
                    }

                    const edges = pick.edgesOf(row, column.date);

                    return (
                        <button
                            type="button"
                            {...pick.handlers(row, column.date)}
                            aria-label={`Edit ${row.roomType.name}, ${row.plan.name}, ${column.date}: ${shown ? cellTitle(shown, row.plan.derived, row.plan.pricingBasis === 'package' ? row.plan.fixedNights : null) || 'no price' : 'no rate'}`}
                            className="group/rate relative block h-full w-full cursor-pointer outline-none select-none focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                            onClick={(event) => {
                                if (pick.endsDrag(event)) {
                                    return;
                                }

                                setEditing({
                                    roomType: row.roomType,
                                    plan: row.plan,
                                    cell,
                                    target,
                                    staged: stagedChange?.current,
                                });
                            }}
                        >
                            {content}
                            {!stagedChange && (
                                <Pencil
                                    aria-hidden
                                    className="absolute top-1 right-1 size-3 text-grid-muted-foreground opacity-0 group-hover/rate:opacity-100 group-focus-visible/rate:opacity-100"
                                />
                            )}
                            {edges && (
                                <span
                                    aria-hidden
                                    className={cn(
                                        'pointer-events-none absolute inset-0 border-dashed border-ring bg-ring/10',
                                        edges.top && 'top-0.5 border-t-2',
                                        edges.bottom && 'bottom-0.5 border-b-2',
                                        edges.left && 'left-0.5 border-l-2',
                                        edges.right && 'right-0.5 border-r-2',
                                    )}
                                />
                            )}
                        </button>
                    );
                }}
            />
            {canManage && (
                <RateCellSheet
                    editing={editing}
                    currency={currency}
                    canEditPackagePrices={canManageInclusions}
                    onApply={onStage}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}
