import { useVirtualizer } from '@tanstack/react-virtual';
import { Pin, PinOff } from 'lucide-react';
import {
    useEffect,
    useImperativeHandle,
    useMemo,
    useRef,
    useState,
} from 'react';
import type { ReactNode, Ref } from 'react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useElementWidth } from '@/hooks/use-element-width';
import { cn } from '@/lib/utils';
import { ColumnHoverStrip, useColumnHover } from './column-hover';
import { nightScrollLeft, PIN_WIDTH, scrollLeftAfterPin } from './column-pin';
import type { DateColumn } from './date-columns';
import { useColumnPinned } from './use-column-pinned';
import type { PinnedGrid } from './use-column-pinned';
import { useViewportFit } from './use-viewport-fit';

export type GridRow = {
    key: string;
    /** A group row is a full-width heading. A plain row has a cell for each column. */
    kind: 'group' | 'row';
};

/** What a parent can ask the grid to do. */
export type DateGridHandle = {
    /** Scroll sideways so the date's column is the first one in view, after the label column when it is pinned. */
    scrollToDate: (date: string) => void;
};

type Props<Row extends GridRow> = {
    ref?: Ref<DateGridHandle>;
    className?: string;
    rows: Row[];
    columns: DateColumn[];
    renderLabel: (row: Row) => ReactNode;
    /** Extra classes for a row, for example a dashed line between the beds of one dorm. */
    rowClassName?: (row: Row) => string | undefined;
    renderCell: (row: Row, column: DateColumn) => ReactNode;
    /** Content for the top-left corner, above the labels, in the date header. */
    renderCorner?: () => ReactNode;
    /** Content for the date cells of a group row. A group row has none unless this is set. */
    renderGroupCell?: (row: Row, column: DateColumn) => ReactNode;
    /** A row that stays at the bottom of the grid while the rows scroll: the label, then a cell for each date. */
    renderFooterLabel?: () => ReactNode;
    renderFooterCell?: (column: DateColumn) => ReactNode;
    footerHeight?: number;
    /** A row that stays under the date header while the rows scroll: the label, then a cell for each date. */
    renderPinnedLabel?: () => ReactNode;
    renderPinnedCell?: (column: DateColumn) => ReactNode;
    /** A layer over the cells of the pinned row, for bars that cover several dates. Works like `renderRowOverlay`. */
    renderPinnedOverlay?: (layout: {
        labelWidth: number;
        columnWidth: number;
        /** Where a sticky name stops: after the label column when it stays in view. */
        stickyLeft: number;
    }) => ReactNode;
    pinnedHeight?: number;
    pinnedSurface?: 'header' | 'cell';
    /**
     * A layer drawn over the cells of a plain row, for a bar that covers several dates. A bar starting in column `i`
     * is `left: labelWidth + i * columnWidth` wide `n * columnWidth`. The layer lets clicks through, so a bar sets
     * `pointer-events-auto` itself.
     */
    renderRowOverlay?: (
        row: Row,
        layout: { labelWidth: number; columnWidth: number },
    ) => ReactNode;
    /**
     * Keep the heading of the group in view under the date header while its rows scroll. The next heading pushes it
     * up as it arrives.
     */
    stickyGroups?: boolean;
    'aria-label': string;
    rowHeight?: number;
    groupHeight?: number;
    columnWidth?: number;
    labelWidth?: number;
    headerHeight?: number;
    /** Room to leave below the grid, in pixels. */
    bottomGap?: number;
    /**
     * Fill the height the parent gives it, for a parent that is a fixed-height flex column (the `fixed` page
     * layout). The grid then does not measure the window.
     */
    fill?: boolean;
    /**
     * Slide the rows to their new place and fade in the rows that appear when rows are added or removed, for example
     * when a heading or row folds. Scrolling never animates.
     */
    animateRows?: boolean;
    /**
     * When the nights do not fill the grid's width, the space after the last night shows this in the header, and its
     * rows are hatched so the space does not read as empty nights. Without it the grid ends at the last night.
     */
    renderAfter?: () => ReactNode;
    /**
     * Shows the pin button at the right end of the top-left corner while the nights do not all fit. It stays at the
     * left edge with the labels scrolled away, so one click brings them back. The browser remembers the choice under
     * this name. Without it the labels always stay in view.
     */
    pinKey?: PinnedGrid;
};

/**
 * The shared date grid engine: a sticky label column, a sticky date header and cells for each row and date.
 * Row and column heights are fixed, and only the rows and columns in view are rendered.
 */
export function DateGrid<Row extends GridRow>({
    ref,
    className,
    rows,
    columns,
    renderLabel,
    renderCell,
    renderCorner,
    renderGroupCell,
    rowClassName,
    renderFooterLabel,
    renderFooterCell,
    footerHeight = 44,
    renderPinnedLabel,
    renderPinnedCell,
    renderPinnedOverlay,
    pinnedHeight = 64,
    pinnedSurface = 'header',
    renderRowOverlay,
    stickyGroups = false,
    'aria-label': ariaLabel,
    rowHeight = 48,
    groupHeight = 36,
    columnWidth = 88,
    labelWidth = 208,
    headerHeight = 48,
    bottomGap = 16,
    fill = false,
    animateRows = false,
    renderAfter,
    pinKey,
}: Props<Row>) {
    const scrollRef = useRef<HTMLDivElement>(null);
    const contentRef = useRef<HTMLDivElement>(null);
    const [pinned, setPinned] = useColumnPinned(pinKey);
    const boxWidth = useElementWidth(scrollRef);
    // The rows that were not there before the last change of rows, kept from render to render. Set while rendering, so
    // a new row has its fade from its first frame.
    const [shown, setShown] = useState<{
        rows: Row[];
        entering: ReadonlySet<string>;
    }>({ rows, entering: new Set() });

    if (animateRows && shown.rows !== rows) {
        const before = new Set(shown.rows.map((row) => row.key));

        setShown({
            rows,
            entering: new Set(
                rows.flatMap((row) => (before.has(row.key) ? [] : [row.key])),
            ),
        });
    }
    const maxHeight = useViewportFit(scrollRef, {
        bottomGap,
        enabled: !fill,
    });

    const rowVirtualizer = useVirtualizer({
        count: rows.length,
        getScrollElement: () => scrollRef.current,
        estimateSize: (index) =>
            rows[index].kind === 'group' ? groupHeight : rowHeight,
        overscan: 6,
    });
    const columnVirtualizer = useVirtualizer({
        horizontal: true,
        count: columns.length,
        getScrollElement: () => scrollRef.current,
        estimateSize: () => columnWidth,
        // The virtualizer counts from the first night. With the labels scrolled away, the nights in their place are
        // before the ones it sees, so they are rendered as overscan.
        overscan: pinned ? 4 : 4 + Math.ceil(labelWidth / columnWidth),
    });

    // The virtualizer keeps the sizes it measured first: a night that changes width (a range stretched to fit its card)
    // or a row that changes height is measured again, so the header, the cells and the bars stay in line.
    useEffect(() => {
        columnVirtualizer.measure();
    }, [columnVirtualizer, columnWidth]);
    useEffect(() => {
        rowVirtualizer.measure();
    }, [rowVirtualizer, rowHeight, groupHeight]);

    useImperativeHandle(ref, () => ({
        scrollToDate: (date) => {
            const index = columns.findIndex((column) => column.date === date);

            if (index >= 0) {
                columnVirtualizer.scrollToOffset(
                    nightScrollLeft(index, columnWidth, labelWidth, pinned),
                );
            }
        },
    }));

    // The grid changes once, to its final place. Then the browser slides it there from where it was as one layer
    // (a transform), so no frame of the slide lays out or renders the rows again.
    const togglePinned = () => {
        const box = scrollRef.current;

        if (box) {
            const before = box.scrollLeft;

            box.scrollLeft = scrollLeftAfterPin(before, labelWidth, !pinned);

            const moved = box.scrollLeft - before;

            if (
                moved !== 0 &&
                !window.matchMedia('(prefers-reduced-motion: reduce)').matches
            ) {
                contentRef.current?.animate(
                    [
                        { transform: `translateX(${moved}px)` },
                        { transform: 'translateX(0)' },
                    ],
                    { duration: 200, easing: 'ease-out' },
                );
            }
        }

        setPinned(!pinned);
    };

    // The row under the pointer is tinted in CSS and its date by a strip, so a move over the cells renders no cell.
    const hover = useColumnHover();
    const todayIndex = columns.findIndex((column) => column.isToday);
    const dates = useMemo(
        () => columns.map((column) => column.date),
        [columns],
    );

    const nightsWidth = labelWidth + columnVirtualizer.getTotalSize();
    // The space after the last night, when the nights do not fill the box and the caller fills it.
    const spare = renderAfter ? Math.max(0, boxWidth - nightsWidth) : 0;
    const totalWidth = nightsWidth + spare;
    const canPin = pinKey !== undefined && nightsWidth > boxWidth;
    // Unpinned, the labels stick only once they are fully off the left edge, so they scroll away with the nights.
    const labelStyle = { width: labelWidth, left: pinned ? 0 : -labelWidth };
    const pinLabel = pinned ? 'Unpin column' : 'Pin column';
    const narrow = columnWidth < 64;
    const rowsHeight = rowVirtualizer.getTotalSize();
    const hasFooter = renderFooterCell !== undefined;
    const hasPinned =
        renderPinnedCell !== undefined || renderPinnedOverlay !== undefined;
    const pinnedOffset = hasPinned ? pinnedHeight : 0;
    const pinnedBackground =
        pinnedSurface === 'cell' ? 'bg-grid-surface' : 'bg-grid-header';
    const virtualColumns = columnVirtualizer.getVirtualItems();

    const rowTop = useMemo(() => {
        let offset = 0;

        return rows.map((row) => {
            const start = offset;

            offset += row.kind === 'group' ? groupHeight : rowHeight;

            return start;
        });
    }, [rows, rowHeight, groupHeight]);
    const scrolled = rowVirtualizer.scrollOffset ?? 0;
    let stuck: { row: Row; push: number } | null = null;

    if (stickyGroups) {
        const groupIndexes = rows.flatMap((row, index) =>
            row.kind === 'group' ? [index] : [],
        );
        const current = groupIndexes.findLast(
            (index) => rowTop[index] < scrolled,
        );

        if (current !== undefined) {
            const next = groupIndexes.find((index) => index > current);
            const nextTop = next === undefined ? Infinity : rowTop[next];

            stuck = {
                row: rows[current],
                push: Math.min(0, nextTop - scrolled - groupHeight),
            };
        }
    }

    const groupCells = (row: Row) =>
        renderGroupCell
            ? virtualColumns.map((virtualColumn) => {
                  const column = columns[virtualColumn.index];

                  return (
                      <div
                          key={column.date}
                          role="gridcell"
                          className="absolute top-0 h-full border-r border-grid-line"
                          style={{
                              left: labelWidth + virtualColumn.start,
                              width: virtualColumn.size,
                          }}
                      >
                          {renderGroupCell(row, column)}
                      </div>
                  );
              })
            : null;

    return (
        <div
            ref={scrollRef}
            role="grid"
            aria-label={ariaLabel}
            aria-rowcount={rows.length + 1}
            aria-colcount={columns.length + 1}
            className={cn(
                'relative overflow-auto overscroll-none rounded-lg border border-grid-line bg-grid-surface text-grid-foreground',
                fill && 'min-h-0 flex-1',
                className,
            )}
            style={
                fill
                    ? undefined
                    : hasFooter
                      ? { height: maxHeight }
                      : { maxHeight }
            }
            onMouseLeave={() => hover.set(null)}
        >
            <div
                ref={contentRef}
                className="relative flex min-h-full flex-col"
                style={{ width: totalWidth }}
            >
                <div
                    role="row"
                    className="sticky top-0 z-20 shrink-0 border-b border-grid-line bg-grid-header"
                    style={{ width: totalWidth, height: headerHeight }}
                >
                    {canPin && (
                        <div
                            role="presentation"
                            className="pointer-events-none absolute inset-0 z-20"
                        >
                            {/* At the right end of the corner. With the names scrolled away it stops at the left edge. */}
                            <div
                                className="sticky flex h-full items-center justify-center border-r border-grid-line bg-grid-header"
                                style={{
                                    width: PIN_WIDTH,
                                    marginLeft: labelWidth - PIN_WIDTH,
                                    left: pinned ? labelWidth - PIN_WIDTH : 0,
                                }}
                            >
                                <Tooltip>
                                    <TooltipTrigger
                                        render={
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon-sm"
                                                aria-label={pinLabel}
                                                className="pointer-events-auto"
                                                onClick={togglePinned}
                                            />
                                        }
                                    >
                                        {pinned ? (
                                            <Pin
                                                aria-hidden
                                                className="fill-current text-primary"
                                            />
                                        ) : (
                                            <PinOff aria-hidden />
                                        )}
                                    </TooltipTrigger>
                                    <TooltipContent side="bottom">
                                        {pinLabel}
                                    </TooltipContent>
                                </Tooltip>
                            </div>
                        </div>
                    )}
                    <div
                        role="columnheader"
                        className={cn(
                            'sticky z-10 flex h-full items-center border-r border-grid-line bg-grid-header px-3',
                            canPin && 'pr-11',
                        )}
                        style={labelStyle}
                    >
                        {renderCorner?.()}
                    </div>
                    <ColumnHoverStrip
                        hover={hover}
                        dates={dates}
                        labelWidth={labelWidth}
                        columnWidth={columnWidth}
                        top={0}
                        height={headerHeight}
                    />
                    {virtualColumns.map((virtualColumn) => {
                        const column = columns[virtualColumn.index];

                        return (
                            <div
                                key={column.date}
                                role="columnheader"
                                aria-label={column.date}
                                aria-current={
                                    column.isToday ? 'date' : undefined
                                }
                                className={cn(
                                    'absolute top-0 flex h-full flex-col items-center justify-center border-r border-grid-line text-xs text-grid-header-foreground tabular-nums',
                                    column.isWeekend && 'bg-grid-weekend',
                                    column.isToday &&
                                        'bg-grid-today font-medium text-grid-today-foreground',
                                )}
                                style={{
                                    left: labelWidth + virtualColumn.start,
                                    width: virtualColumn.size,
                                }}
                                onMouseEnter={() => hover.set(column.date)}
                            >
                                {/* A narrow night (a month on screen) shows the weekday's letter and the day only. */}
                                <span>
                                    {narrow
                                        ? column.weekday.slice(0, 1)
                                        : column.weekday}
                                </span>
                                <span
                                    className={cn(
                                        'text-sm',
                                        column.isToday
                                            ? 'text-grid-today-foreground'
                                            : 'text-grid-foreground',
                                    )}
                                >
                                    {narrow
                                        ? column.day
                                        : `${column.day} ${column.month}`}
                                </span>
                            </div>
                        );
                    })}
                    {spare > 0 && (
                        <div
                            className="absolute top-0 flex h-full items-center gap-2 overflow-hidden px-3"
                            style={{ left: nightsWidth, width: spare }}
                        >
                            {renderAfter?.()}
                        </div>
                    )}
                </div>
                {hasPinned && (
                    <div
                        role="row"
                        className={cn(
                            'sticky z-20 shrink-0 border-b border-grid-line',
                            pinnedBackground,
                        )}
                        style={{
                            top: headerHeight,
                            width: totalWidth,
                            height: pinnedHeight,
                        }}
                    >
                        <div
                            role="rowheader"
                            className={cn(
                                'sticky z-10 flex h-full items-center border-r border-grid-line px-3',
                                pinnedBackground,
                            )}
                            style={labelStyle}
                        >
                            {renderPinnedLabel?.()}
                        </div>
                        {virtualColumns.map((virtualColumn) => {
                            const column = columns[virtualColumn.index];

                            return (
                                <div
                                    key={column.date}
                                    role="gridcell"
                                    className={cn(
                                        'absolute top-0 h-full border-r border-grid-line',
                                        column.isToday && 'bg-grid-today-soft',
                                    )}
                                    style={{
                                        left: labelWidth + virtualColumn.start,
                                        width: virtualColumn.size,
                                    }}
                                >
                                    {renderPinnedCell?.(column)}
                                </div>
                            );
                        })}
                        {renderPinnedOverlay && (
                            <div className="pointer-events-none absolute inset-0">
                                {renderPinnedOverlay({
                                    labelWidth,
                                    columnWidth,
                                    stickyLeft: pinned ? labelWidth : 0,
                                })}
                            </div>
                        )}
                    </div>
                )}
                {stuck && (
                    <div
                        role="presentation"
                        className="sticky z-15 shrink-0 border-b border-grid-line bg-grid-group"
                        style={{
                            top: headerHeight + pinnedOffset,
                            width: totalWidth,
                            height: groupHeight,
                            marginBottom: -groupHeight,
                            transform: `translateY(${stuck.push}px)`,
                        }}
                    >
                        <div
                            className={cn(
                                'sticky z-10 flex h-full items-center border-r border-grid-line bg-grid-group px-3',
                            )}
                            style={labelStyle}
                        >
                            <div className="relative min-w-0 flex-1">
                                {renderLabel(stuck.row)}
                            </div>
                        </div>
                        {groupCells(stuck.row)}
                    </div>
                )}
                <div
                    aria-hidden
                    className="flex-1"
                    style={{ minHeight: rowsHeight }}
                />
                {/* Today's tint is behind the cells too, under the hover tint, so both show. */}
                {todayIndex >= 0 && (
                    <div
                        aria-hidden
                        className="pointer-events-none absolute bg-grid-today-soft"
                        style={{
                            top: headerHeight + pinnedOffset,
                            height: rowsHeight,
                            left: labelWidth + todayIndex * columnWidth,
                            width: columnWidth,
                        }}
                    />
                )}
                <ColumnHoverStrip
                    hover={hover}
                    dates={dates}
                    labelWidth={labelWidth}
                    columnWidth={columnWidth}
                    top={headerHeight + pinnedOffset}
                    height={rowsHeight}
                />
                {rowVirtualizer.getVirtualItems().map((virtualRow) => {
                    const row = rows[virtualRow.index];
                    const isGroup = row.kind === 'group';

                    return (
                        <div
                            key={row.key}
                            role="row"
                            data-row-key={isGroup ? undefined : row.key}
                            aria-rowindex={virtualRow.index + 2}
                            className={cn(
                                'group/grid-row absolute left-0 border-b border-grid-line',
                                isGroup && 'bg-grid-group',
                                rowClassName?.(row),
                                animateRows &&
                                    'transition-[top] duration-200 ease-out motion-reduce:transition-none',
                                animateRows &&
                                    shown.entering.has(row.key) &&
                                    'animate-in duration-200 fade-in-0 motion-reduce:animate-none',
                            )}
                            style={{
                                top:
                                    headerHeight +
                                    pinnedOffset +
                                    virtualRow.start,
                                height: virtualRow.size,
                                width: totalWidth,
                            }}
                        >
                            <div
                                role="rowheader"
                                className={cn(
                                    'sticky z-10 flex h-full items-center border-r border-grid-line px-3',
                                    isGroup
                                        ? 'bg-grid-group'
                                        : 'bg-grid-surface',
                                )}
                                style={labelStyle}
                                onMouseEnter={() => hover.set(null)}
                            >
                                {!isGroup && (
                                    <span
                                        aria-hidden
                                        className="pointer-events-none absolute inset-0 hidden bg-grid-hover group-hover/grid-row:block"
                                    />
                                )}
                                <div className="relative min-w-0 flex-1">
                                    {renderLabel(row)}
                                </div>
                            </div>
                            {isGroup && groupCells(row)}
                            {!isGroup &&
                                virtualColumns.map((virtualColumn) => {
                                    const column = columns[virtualColumn.index];

                                    return (
                                        <div
                                            key={column.date}
                                            role="gridcell"
                                            className={cn(
                                                'absolute top-0 h-full border-r border-grid-line group-hover/grid-row:bg-grid-hover',
                                                column.isWeekend &&
                                                    'bg-grid-weekend',
                                            )}
                                            style={{
                                                left:
                                                    labelWidth +
                                                    virtualColumn.start,
                                                width: virtualColumn.size,
                                            }}
                                            onMouseEnter={() =>
                                                hover.set(column.date)
                                            }
                                        >
                                            {renderCell(row, column)}
                                        </div>
                                    );
                                })}
                            {!isGroup && renderRowOverlay && (
                                <div className="pointer-events-none absolute inset-0">
                                    {renderRowOverlay(row, {
                                        labelWidth,
                                        columnWidth,
                                    })}
                                </div>
                            )}
                        </div>
                    );
                })}
                {spare > 0 && (
                    <div
                        aria-hidden
                        className="pointer-events-none absolute bg-[repeating-linear-gradient(135deg,transparent_0_6px,var(--color-border)_6px_12px)] opacity-40"
                        style={{
                            top: headerHeight + pinnedOffset,
                            left: nightsWidth,
                            width: spare,
                            height: rowsHeight,
                        }}
                    />
                )}
                {hasFooter && (
                    <div
                        role="row"
                        className="sticky bottom-0 z-20 shrink-0 border-t border-grid-line bg-grid-header"
                        style={{ width: totalWidth, height: footerHeight }}
                    >
                        <div
                            role="rowheader"
                            className={cn(
                                'sticky z-10 flex h-full items-center border-r border-grid-line bg-grid-header px-3',
                            )}
                            style={labelStyle}
                        >
                            {renderFooterLabel?.()}
                        </div>
                        {virtualColumns.map((virtualColumn) => {
                            const column = columns[virtualColumn.index];

                            return (
                                <div
                                    key={column.date}
                                    role="gridcell"
                                    className={cn(
                                        'absolute top-0 h-full border-r border-grid-line',
                                        column.isToday && 'bg-grid-today-soft',
                                    )}
                                    style={{
                                        left: labelWidth + virtualColumn.start,
                                        width: virtualColumn.size,
                                    }}
                                >
                                    {renderFooterCell(column)}
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>
        </div>
    );
}
