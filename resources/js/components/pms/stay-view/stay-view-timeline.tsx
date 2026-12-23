import { DndContext, DragOverlay } from '@dnd-kit/core';
import { router } from '@inertiajs/react';
import { ArrowLeftRight } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { PointerEvent, ReactNode, Ref } from 'react';
import { buildDateColumns } from '@/components/pms/grid/date-columns';
import { DateGrid } from '@/components/pms/grid/date-grid';
import type { DateGridHandle } from '@/components/pms/grid/date-grid';
import type { PinnedGrid } from '@/components/pms/grid/use-column-pinned';
import { useScreenSize, useShortScreen } from '@/hooks/use-screen-size';
import { cn } from '@/lib/utils';
import { show as reservationShow } from '@/routes/reservations';
import { cellActions, takenNights } from './bookable-cell';
import type { CellAction } from './bookable-cell';
import { BlockBar } from './block-bar';
import { cellName, openBooking, PickMenu } from './cell-actions';
import type { BlockCell } from './cell-actions';
import {
    pickActions,
    pickLabel,
    pickLimit,
    pickNights,
    rowIndexAt,
} from './pick-nights';
import type { NightPick } from './pick-nights';
import { clickOrDoubleClick } from './click-or-double-click';
import { cellValues, facilityUnitKey, headingTotals } from './cell-values';
import type { CellValue } from './cell-values';
import { DayUseBar } from './day-use-bar';
import { rowOnNight, rowTakesDrop } from './drop-target';
import { FacilityDayCell, FacilityLabel } from './facility-row';
import {
    buildFacilityRows,
    cellsByKey,
    facilityCellKey,
    facilityCellView,
} from './facility-rows';
import { filterStays } from './filter-stays';
import { foldedHeadings, foldRows, NO_FOLDS, toggleFold } from './fold-rows';
import type { Folds } from './fold-rows';
import { buildRows } from './group-rows';
import {
    InventoryCells,
    inventoryHeight,
    InventoryLabels,
} from './inventory-footer';
import type { InventoryRowStyle } from './inventory-footer';
import { timelineSizes, WIDE_NIGHT } from './timeline-sizes';
import type { TimelineDensity } from './timeline-sizes';
import {
    NightlyRateCell,
    NightlyRateHoverCard,
    NightlyRateLabel,
    RatePlanMenu,
    RatePlanRowLabel,
} from './nightly-rate-row';
import {
    planChoices,
    plansOnDate,
    MIXED_ROOM_TYPES_HINT,
    mixesRoomTypes,
    resolveChoice,
    togglePlan,
} from './nightly-rate';
import type { RateChoice } from './nightly-rate';
import {
    barBox,
    blockBarInputs,
    dayUseCellKey,
    dayUseMarkers,
    lastNightOf,
    projectBars,
    stayBarInputs,
} from './project-bars';
import {
    BedOnlyLabel,
    CountCell,
    FoldLabel,
    GroupLabel,
    LaneLabel,
    RoomLabel,
} from './room-row';
import { PickCell } from './pick-cell';
import {
    inSpan,
    ratePickPlans,
    ratePickSpan,
} from '@/components/pms/grid/rate-pick';
import { ratePlanRows, withRatePlanRows } from './rate-plan-rows';
import type { RatePickSpan } from '@/components/pms/grid/rate-pick';
import { dayAfter, dayLabel, placeLabel } from './stay-places';
import type { OccupancyPosition, TimelineLayout } from './row-label';
import { addDays } from './resize-target';
import { StayBar } from './stay-bar';
import { windowLength } from './stay-view-url';
import { inventoryByKind, orderForPosition } from './summarize-inventory';
import { TimelineDatesDialog } from './timeline-dates-dialog';
import { SwapRoomDialog } from '@/components/pms/reservations/swap-room-dialog';
import { TimelineMoveDialog } from './timeline-move-dialog';
import { TimelineMoveStayDialog } from './timeline-move-stay-dialog';
import { unassignedLanes } from './unassigned-lane';
import { UnblockDialog } from './unblock-dialog';
import { nightsIn, nightsRange } from './unblock-plan';
import { useUnblockPick } from './use-unblock-pick';
import type { UnblockOutline } from './use-unblock-pick';
import { useEdgeDrag } from './use-edge-drag';
import { lockToVerticalAxis, useTimelineDrag } from './use-timeline-drag';

type Filters = App.Data.StayView.StayViewFiltersData;
type Room = App.Data.StayView.RoomRowData;

/**
 * Nights picked on empty cells: the pressed row and column, the pressed cell's top left corner on screen, the rooms and
 * beds of the rows picked so far, and the nights. `released` once the press ends, while the cell menu is open.
 */
type Pick = {
    startRow: number;
    start: number;
    left: number;
    top: number;
    rooms: Room[];
    nights: NightPick;
    released: boolean;
};

/** The height of the pinned rate row, in pixels. */
const PINNED_RATE_HEIGHT = 48;

/**
 * The Timeline View grid: rooms and beds by night, with stay and block bars drawn over the cells. Filtering, grouping,
 * the bar positions, the footer counts and the rate row are all worked out here from the loaded props. A stay bar can
 * be dragged to another room or bed: rows that cannot take it are greyed out, the drop shows where the unit goes, and
 * a confirm Dialog saves it. Dragging the edge of a bar changes the arrival or the departure the same way. A click on
 * an empty cell, or a drag along empty cells of a row, picks nights and opens the cell menu for them. A click or drag on
 * a block bar unblocks it, after a confirm Dialog.
 */
export function StayViewTimeline({
    gridRef,
    window,
    weekendDays,
    rooms,
    stays,
    blocks,
    dayUses,
    rates,
    facilities,
    facilityCells,
    filters,
    showRates,
    cellValue = 'bars',
    folds,
    onFoldsChange,
    rateChoice,
    currency,
    canViewReservations,
    onBookFacility,
    onViewFacilityDay,
    canManageReservations,
    canOverrideRestrictions,
    canWaiveFees,
    canBlockRooms,
    onOpenStay,
    onBlockRoom,
    onEditRate,
    onRateChoiceChange,
    density = 'default',
    occupancyPosition = 'bottom',
    occupancyRows = 'split',
    showRoomStatus = true,
    renderAfterDates,
    columnWidth,
    pinKey,
}: {
    gridRef: Ref<DateGridHandle>;
    window: App.Data.StayView.StayViewWindowData;
    weekendDays: number[];
    rooms: App.Data.StayView.RoomRowData[];
    stays: App.Data.StayView.StayData[];
    blocks: App.Data.StayView.BlockData[];
    dayUses: App.Data.StayView.DayUseData[];
    rates: App.Data.StayView.RatePriceRowData[];
    /** The facility rows, or an empty list when the section is off. */
    facilities: App.Data.Facilities.FacilityTimelineRowData[];
    facilityCells: App.Data.Facilities.FacilityDayCellData[];
    filters: Filters;
    showRates: boolean;
    /** What a folded row shows. Bars folds only dorms. */
    cellValue?: CellValue;
    /** Which headings and rows are folded, when the page saves them. Left out, the grid keeps them itself. */
    folds?: Folds;
    onFoldsChange?: (folds: Folds) => void;
    rateChoice: RateChoice;
    currency: App.Data.Property.CurrencyData | null;
    canViewReservations: boolean;
    /** Opens Book facility for a facility and date. Left out without `facilities.book`. */
    onBookFacility?: (
        facility: App.Data.Facilities.FacilityTimelineRowData,
        date: string,
    ) => void;
    /** Opens the day Sheet of an activity or facility. */
    onViewFacilityDay?: (
        facility: App.Data.Facilities.FacilityTimelineRowData,
        date: string,
    ) => void;
    canManageReservations: boolean;
    canOverrideRestrictions: boolean;
    canWaiveFees: boolean;
    canBlockRooms: boolean;
    onOpenStay: (unitId: number) => void;
    onBlockRoom: (cell: BlockCell) => void;
    /**
     * Opens the rate sheet of a room type on the nights picked in the rate row, from `from` to `to` (both included),
     * starting with one plan. Left out when prices cannot be edited.
     */
    onEditRate?: (range: {
        ratePlanId: number;
        /** Every plan a drag down plan rows picked, top first. Left out for one plan. */
        ratePlanIds?: number[];
        roomTypeId: number;
        from: string;
        to: string;
    }) => void;
    /** Picks the rate plans the prices come from, from the menu in the date header's corner. */
    onRateChoiceChange?: (choice: Required<RateChoice>) => void;
    /** Compact rows and narrow nights, to see a month at once. */
    density?: TimelineDensity;
    /** Where the occupancy rows stay while the rooms scroll. */
    occupancyPosition?: OccupancyPosition;
    /** Which occupancy rows a property that sells rooms and beds shows: Total, Split or Both. */
    occupancyRows?: App.Enums.TimelineOccupancyRows;
    /** Whether room rows show their housekeeping and do-not-disturb icons. */
    showRoomStatus?: boolean;
    /** The links after the last night, shown when the nights leave space on the right. */
    renderAfterDates?: () => ReactNode;
    /** A night's width in pixels in place of the density's, for a view fitted to the screen (the group 2 weeks). */
    columnWidth?: number;
    /** Shows the pin button in the grid's corner, and the name its choice is remembered under. */
    pinKey?: PinnedGrid;
}) {
    const screen = useScreenSize();
    const {
        density: shownDensity,
        rowHeight: ROW_HEIGHT,
        labelWidth: LABEL_WIDTH,
        groupHeight: GROUP_HEIGHT,
        columnWidth: NIGHT_WIDTH,
    } = timelineSizes(density, screen);
    const COLUMN_WIDTH = columnWidth ?? NIGHT_WIDTH;
    // On a phone held sideways the occupancy is one slim row of every unit, so more rooms show.
    const slim = useShortScreen() && density !== 'compact';
    const layout: TimelineLayout =
        shownDensity === 'oneLine' ? 'compact' : 'normal';
    const labelOptions = {
        layout,
        groupBy: filters.groupBy,
        showStatus: showRoomStatus,
    };
    const [ownFolds, setOwnFolds] = useState<Folds>(NO_FOLDS);
    const activeFolds = folds ?? ownFolds;
    const changeFolds = onFoldsChange ?? setOwnFolds;
    const toggle = (key: string) => changeFolds(toggleFold(activeFolds, key));
    const numbers = cellValue !== 'bars';
    const [hoveredReservation, setHoveredReservation] = useState<number | null>(
        null,
    );
    const [stayClicks] = useState(() => clickOrDoubleClick());

    useEffect(() => stayClicks.cancel, [stayClicks]);

    const dates = useMemo(() => {
        const length = windowLength({ from: window.from, to: window.to });

        return Array.from({ length }, (_, offset) =>
            addDays(window.from, offset),
        );
    }, [window.from, window.to]);
    const columns = useMemo(
        () => buildDateColumns(dates, window.today, weekendDays),
        [dates, window.today, weekendDays],
    );

    const visible = useMemo(
        () => filterStays(rooms, stays, filters),
        [rooms, stays, filters],
    );
    // Lane names and order come from every room, so a room group or status filter does not rename or reorder them.
    const unassigned = useMemo(
        () => unassignedLanes(visible.stays, rooms),
        [visible.stays, rooms],
    );
    // The Activities and Facilities sections come after the rooms, above the sticky Available footer. Every heading
    // open first, for the heading totals and to know which headings Collapse all folds.
    const unfolded = useMemo(
        () => [
            ...buildRows(
                visible.rooms,
                filters.groupBy,
                new Set(),
                unassigned.lanes,
            ),
            ...buildFacilityRows(facilities, new Set()),
        ],
        [visible.rooms, filters.groupBy, unassigned.lanes, facilities],
    );
    const choice = useMemo(
        () => resolveChoice(rates, rateChoice),
        [rates, rateChoice],
    );
    const hasRates = showRates && rates.length > 0;
    // A price is only right next to the rooms it is for: in the heading of a room type group, or in one row when the
    // rooms on screen are all of one room type.
    const priceInGroups = hasRates && filters.groupBy === 'room_type';
    const shownTypes = new Set(visible.rooms.map((room) => room.roomTypeId));
    const pinnedType =
        hasRates && !priceInGroups && shownTypes.size === 1
            ? visible.rooms[0]
            : null;
    // With several plans picked, each plan has its own row: under each room type heading, or at the top when the rooms
    // on screen are all of one room type.
    const severalPlans = choice.ratePlanIds.length > 1;
    const pinnedRate = severalPlans ? null : pinnedType;
    const rows = useMemo(() => {
        const folded = foldedHeadings(unfolded, activeFolds);
        const planRows =
            severalPlans && pinnedType
                ? ratePlanRows(rates, pinnedType.roomTypeId, choice.ratePlanIds)
                : [];
        const built = foldRows(
            [
                ...buildRows(
                    visible.rooms,
                    filters.groupBy,
                    folded,
                    unassigned.lanes,
                ),
                ...buildFacilityRows(facilities, folded),
            ],
            { numbers, folds: activeFolds },
        );

        return [
            ...planRows,
            ...(severalPlans && priceInGroups
                ? withRatePlanRows(built, rates, choice.ratePlanIds)
                : built),
        ];
    }, [
        unfolded,
        activeFolds,
        visible.rooms,
        filters.groupBy,
        unassigned.lanes,
        facilities,
        numbers,
        severalPlans,
        pinnedType,
        priceInGroups,
        rates,
        choice.ratePlanIds,
    ]);
    const rowIndexOf = useMemo(
        () => new Map(rows.map((row, index) => [row.key, index])),
        [rows],
    );
    const facilityCellMap = useMemo(
        () => cellsByKey(facilityCells),
        [facilityCells],
    );
    const roomByKey = useMemo(
        () => new Map(visible.rooms.map((room) => [room.key, room])),
        [visible.rooms],
    );
    const bars = useMemo(() => {
        const stayById = new Map(
            visible.stays.map((stay) => [stay.unitId, stay]),
        );
        const markers = dayUseMarkers(dayUses, visible.rooms, dates);
        const dayUseCells = new Set(
            markers.map((marker) =>
                dayUseCellKey(marker.rowKey, dates[marker.column]),
            ),
        );
        const stayBars = projectBars(
            stayBarInputs(visible.stays),
            dates,
            dayUseCells,
        ).map((bar) => ({
            // A bar with no room is drawn in its sub-row of the lane. The stay keeps its own segment.
            bar: {
                ...bar,
                rowKey: unassigned.subRowOf.get(bar.id) ?? bar.rowKey,
            },
            stay: stayById.get(Number(bar.id.split('-')[1])),
        }));
        const blockList = blockBarInputs(blocks, visible.rooms);
        const blockById = new Map(blocks.map((block) => [block.id, block]));
        const blockBars = projectBars(blockList, dates).map((bar) => ({
            bar,
            block: blockById.get(Number(bar.id.split('-')[1])),
        }));

        return { stayBars, blockBars, markers };
    }, [
        visible.stays,
        visible.rooms,
        blocks,
        dayUses,
        dates,
        unassigned.subRowOf,
    ]);
    const inventory = useMemo(
        () =>
            orderForPosition(
                inventoryByKind({
                    rooms,
                    visibleRooms: visible.rooms,
                    stays: visible.stays,
                    blocks,
                    dates,
                    mode: slim ? 'total' : occupancyRows,
                }),
                occupancyPosition,
            ),
        [
            rooms,
            visible.rooms,
            visible.stays,
            blocks,
            dates,
            occupancyRows,
            occupancyPosition,
            slim,
        ],
    );
    const occupancyStyle: InventoryRowStyle =
        layout === 'compact'
            ? 'percent'
            : COLUMN_WIDTH < WIDE_NIGHT
              ? 'stacked'
              : 'line';
    const occupancyHeight = inventoryHeight(inventory, occupancyStyle, slim);
    const occupancyOnTop = occupancyPosition === 'top';
    const occupancyCell = (date: string) => (
        <InventoryCells
            kinds={inventory}
            date={date}
            style={occupancyStyle}
            compact={layout === 'compact'}
            slim={slim}
        />
    );

    const dateIndex = useMemo(
        () => new Map(dates.map((date, index) => [date, index])),
        [dates],
    );
    const counts = useMemo(
        () =>
            cellValues({
                rooms: visible.rooms,
                stays: visible.stays,
                blocks,
                facilities,
                facilityCells,
                dates,
            }),
        [
            visible.rooms,
            visible.stays,
            blocks,
            facilities,
            facilityCells,
            dates,
        ],
    );
    const totals = useMemo(
        () => (numbers ? headingTotals(unfolded, counts, dates) : new Map()),
        [numbers, unfolded, counts, dates],
    );

    const taken = useMemo(
        () => takenNights(visible.rooms, visible.stays, blocks, dates),
        [visible.rooms, visible.stays, blocks, dates],
    );

    const limit = pickLimit({
        canManageReservations,
        businessDate: window.businessDate,
        today: window.today,
    });
    const [pick, setPick] = useState<Pick | null>(null);
    const dragging = pick !== null && !pick.released;

    // Esc drops a drag in progress. An open cell menu closes on Esc by itself.
    useEffect(() => {
        if (!dragging) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setPick(null);
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [dragging]);

    /** What a click on one empty cell would offer. An empty list means the cell takes no press. */
    const actionsFor = (rowKey: string, date: string): CellAction[] =>
        cellActions({
            canManageReservations,
            canBlockRooms,
            rowKey,
            date,
            businessDate: window.businessDate,
            today: window.today,
            taken,
        });
    const actionsOf = (current: Pick): CellAction[] =>
        pickActions({
            rooms: current.rooms,
            pick: current.nights,
            canManageReservations,
            canBlockRooms,
            today: window.today,
        });
    // The pick only fills the form or the Dialog: booking and blocking keep their own checks.
    const runAction = (action: CellAction, current: Pick) => {
        setPick(null);

        if (action === 'booking') {
            openBooking(
                current.rooms,
                current.nights.firstNight,
                dayAfter(current.nights.lastNight),
            );
        } else {
            onBlockRoom({
                rooms: current.rooms,
                date: current.nights.firstNight,
                lastNight: current.nights.lastNight,
            });
        }
    };
    // With one action the release runs it at once; with two the cell menu opens on the pick.
    const finishPick = (current: Pick) => {
        const actions = actionsOf(current);

        if (actions.length === 1) {
            runAction(actions[0], current);
        } else if (actions.length > 1) {
            setPick({ ...current, released: true });
        } else {
            setPick(null);
        }
    };
    // Rows have fixed heights, so the row under the pointer is found by walking them from the pressed row.
    const rowHeights = useMemo(
        () =>
            rows.map((row) =>
                row.kind === 'group' ? GROUP_HEIGHT : ROW_HEIGHT,
            ),
        [rows, GROUP_HEIGHT, ROW_HEIGHT],
    );
    const unblock = useUnblockPick({
        enabled: canBlockRooms,
        rows,
        rowHeights,
        rowIndexOf,
        dates,
        blocks,
        rooms: visible.rooms,
        today: window.today,
        columnWidth: COLUMN_WIDTH,
    });
    const pickRoomOf = (index: number): Room | null => {
        const row = rows[index];

        return row.kind === 'row' &&
            row.room !== null &&
            !row.facility &&
            !('tally' in row)
            ? row.room
            : null;
    };
    /** The pick from the pressed cell to the row and column under the pointer. */
    const pickTo = (
        current: Omit<Pick, 'rooms' | 'nights' | 'released'>,
        targetRow: number,
        targetColumn: number,
    ): Pick | null => {
        const step = targetRow < current.startRow ? -1 : 1;
        const walked: { key: string; room: Room; index: number }[] = [];

        for (
            let index = current.startRow;
            index !== targetRow + step;
            index += step
        ) {
            const room = pickRoomOf(index);

            if (room) {
                walked.push({ key: rows[index].key, room, index });
            }
        }

        const nights = pickNights({
            rowKeys: walked.map((row) => row.key),
            from: dates[current.start],
            to: dates[Math.min(Math.max(targetColumn, 0), dates.length - 1)],
            dates,
            taken,
            limit,
        });

        if (nights === null) {
            return null;
        }

        const picked = walked
            .slice(0, nights.rowKeys.length)
            .sort((first, second) => first.index - second.index);

        return {
            ...current,
            rooms: picked.map((row) => row.room),
            nights: { ...nights, rowKeys: picked.map((row) => row.key) },
            released: false,
        };
    };
    const startPick = (
        rowIndex: number,
        date: string,
        corner: { left: number; top: number },
    ): Pick | null => {
        const start = dates.indexOf(date);

        if (rowIndex < 0 || start < 0) {
            return null;
        }

        return pickTo(
            { startRow: rowIndex, start, ...corner },
            rowIndex,
            start,
        );
    };
    const movePick = (event: PointerEvent<HTMLButtonElement>) => {
        if (pick === null || pick.released) {
            return;
        }

        const next = pickTo(
            pick,
            rowIndexAt(rowHeights, pick.startRow, event.clientY - pick.top),
            pick.start + Math.floor((event.clientX - pick.left) / COLUMN_WIDTH),
        );

        if (
            next !== null &&
            (next.nights.firstNight !== pick.nights.firstNight ||
                next.nights.lastNight !== pick.nights.lastNight ||
                next.nights.rowKeys.join() !== pick.nights.rowKeys.join())
        ) {
            setPick(next);
        }
    };

    /** The prices of every plan by `{plan id}|{room type id}`, then by date. */
    const pricesByPlan = useMemo(
        () =>
            new Map(
                rates.map((row) => [
                    `${row.ratePlanId}|${row.roomTypeId}`,
                    new Map(row.days.map((day) => [day.date, day])),
                ]),
            ),
        [rates],
    );
    const planName =
        planChoices(rates).find((plan) => plan.id === choice.ratePlanId)
            ?.name ?? null;
    /**
     * A drag along a room type's prices: the pressed plan, column and row, where the pressed cell starts, and the
     * nights and plans so far. Down or up it takes more plan rows of the same room type.
     */
    const [ratePick, setRatePick] = useState<{
        roomTypeId: number;
        ratePlanId: number;
        start: number;
        startRow: number | null;
        left: number;
        top: number;
        span: RatePickSpan;
        planIds: number[];
    } | null>(null);

    // Esc drops a rate pick in progress.
    useEffect(() => {
        if (ratePick === null) {
            return;
        }

        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setRatePick(null);
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, [ratePick]);

    /** The nights and plans from the pressed cell to the one under the pointer. */
    const ratePickAt = (event: PointerEvent<HTMLButtonElement>) => {
        if (ratePick === null) {
            return null;
        }

        const span = ratePickSpan(
            dates,
            ratePick.start,
            ratePick.start +
                Math.floor((event.clientX - ratePick.left) / COLUMN_WIDTH),
            window.today,
        );
        const planIds =
            ratePick.startRow === null
                ? [ratePick.ratePlanId]
                : ratePickPlans(
                      rows,
                      ratePick.startRow,
                      rowIndexAt(
                          rowHeights,
                          ratePick.startRow,
                          event.clientY - ratePick.top,
                      ),
                  );

        return span && planIds.length > 0 ? { span, planIds } : null;
    };

    const priceCell = (
        roomTypeId: number,
        roomTypeName: string,
        date: string,
        /** Left out for the chosen plan. */
        planId?: number,
        /** The plan row's key, so a drag can go down or up across plan rows. Left out for a heading's price. */
        rowKey?: string,
    ) => {
        const ratePlanId = planId ?? choice.ratePlanId;
        const prices =
            ratePlanId === null
                ? undefined
                : pricesByPlan.get(`${ratePlanId}|${roomTypeId}`);
        // Only a room type the plan sells has a price to set, and a past night sells nothing.
        const editable =
            onEditRate !== undefined &&
            ratePlanId !== null &&
            prices !== undefined &&
            date >= window.today;
        const inPick =
            ratePick !== null &&
            ratePick.roomTypeId === roomTypeId &&
            ratePlanId !== null &&
            ratePick.planIds.includes(ratePlanId);
        const span = inPick ? ratePick.span : null;
        const picked = inSpan(span, date);
        const firstPlan = inPick && ratePick.planIds[0] === ratePlanId;
        const lastPlan = inPick && ratePick.planIds.at(-1) === ratePlanId;

        return (
            <div className="relative h-full">
                <NightlyRateHoverCard
                    roomTypeName={roomTypeName}
                    date={date}
                    plans={plansOnDate(rates, roomTypeId, date)}
                    chosenPlanId={ratePlanId}
                    currency={currency}
                    onEdit={
                        editable
                            ? () =>
                                  onEditRate({
                                      ratePlanId: ratePlanId as number,
                                      roomTypeId,
                                      from: date,
                                      to: date,
                                  })
                            : undefined
                    }
                    onEditPlan={
                        onEditRate && date >= window.today
                            ? (ratePlanId) =>
                                  onEditRate({
                                      ratePlanId,
                                      roomTypeId,
                                      from: date,
                                      to: date,
                                  })
                            : undefined
                    }
                    pick={
                        editable
                            ? {
                                  active: ratePick !== null,
                                  onPress: (event) => {
                                      const start = dates.indexOf(date);
                                      const first = ratePickSpan(
                                          dates,
                                          start,
                                          start,
                                          window.today,
                                      );
                                      const box =
                                          event.currentTarget.getBoundingClientRect();

                                      if (first) {
                                          setRatePick({
                                              roomTypeId,
                                              ratePlanId: ratePlanId as number,
                                              start,
                                              startRow:
                                                  rowKey === undefined
                                                      ? null
                                                      : (rowIndexOf.get(
                                                            rowKey,
                                                        ) ?? null),
                                              left: box.left,
                                              top: box.top,
                                              span: first,
                                              planIds: [ratePlanId as number],
                                          });
                                      }
                                  },
                                  onMove: (event) => {
                                      const next = ratePickAt(event);

                                      if (
                                          ratePick !== null &&
                                          next &&
                                          (next.span.from !==
                                              ratePick.span.from ||
                                              next.span.to !==
                                                  ratePick.span.to ||
                                              next.planIds.join() !==
                                                  ratePick.planIds.join())
                                      ) {
                                          setRatePick({ ...ratePick, ...next });
                                      }
                                  },
                                  // The pick is read from the release itself: the last move may not have rendered yet.
                                  onRelease: (event) => {
                                      const next = ratePickAt(event);

                                      if (ratePick !== null && next) {
                                          onEditRate({
                                              ratePlanId: next.planIds[0],
                                              ratePlanIds: next.planIds,
                                              roomTypeId: ratePick.roomTypeId,
                                              ...next.span,
                                          });
                                      }

                                      setRatePick(null);
                                  },
                                  onCancel: () => setRatePick(null),
                              }
                            : undefined
                    }
                >
                    <NightlyRateCell
                        day={prices?.get(date)}
                        currency={currency}
                    />
                </NightlyRateHoverCard>
                {picked && span && (
                    <div
                        aria-hidden
                        className={cn(
                            'pointer-events-none absolute inset-x-0 inset-y-0 border-dashed border-ring bg-ring/10',
                            firstPlan && 'top-0.5 border-t-2',
                            lastPlan && 'bottom-0.5 border-b-2',
                            date === span.from && 'left-0.5 border-l-2',
                            date === span.to && 'right-0.5 border-r-2',
                        )}
                    />
                )}
            </div>
        );
    };
    const timelineDrag = useTimelineDrag({
        enabled: canManageReservations,
        canOverrideRestrictions,
        businessDate: window.businessDate,
        dates,
        labelWidth: LABEL_WIDTH,
        columnWidth: COLUMN_WIDTH,
        placeName: (rowKey) => {
            const room = roomByKey.get(rowKey);

            return room ? placeLabel(room) : 'That room';
        },
    });
    const edgeDrag = useEdgeDrag({
        enabled: canManageReservations,
        canOverrideRestrictions,
        businessDate: window.businessDate,
        dates,
        labelWidth: LABEL_WIDTH,
        columnWidth: COLUMN_WIDTH,
    });
    const { drag, move } = timelineDrag;
    const { outline } = edgeDrag;
    const { stayOutline } = timelineDrag;
    // The dashed outline: the nights a moved unit takes in the new row, the new place of a stay dragged sideways, or
    // the new span of a stay whose edge is dragged.
    const dropBar = useMemo(() => {
        const shifted = drag?.shifted ?? (drag ? null : stayOutline);
        const span = shifted
            ? {
                  rowKey: shifted.rowKey,
                  firstNight: shifted.arrivalDate,
                  lastNight: lastNightOf(shifted.departureDate),
                  stayFirstNight: shifted.arrivalDate,
                  stayLastNight: lastNightOf(shifted.departureDate),
              }
            : drag?.drop
              ? {
                    rowKey: drag.drop.rowKey,
                    firstNight: drag.drop.fromNight,
                    lastNight: lastNightOf(drag.stay.departureDate),
                    stayFirstNight: drag.stay.arrivalDate,
                    stayLastNight: lastNightOf(drag.stay.departureDate),
                }
              : outline
                ? {
                      rowKey: outline.rowKey,
                      firstNight: outline.arrivalDate,
                      lastNight: lastNightOf(outline.departureDate),
                      stayFirstNight: outline.arrivalDate,
                      stayLastNight: lastNightOf(outline.departureDate),
                  }
                : null;

        return span
            ? (projectBars(
                  [{ id: 'drop', ...span, halfCells: true }],
                  dates,
              )[0] ?? null)
            : null;
    }, [drag, stayOutline, outline, dates]);
    const movedFromKey = move
        ? rowOnNight(move.stay, move.drop.fromNight)
        : null;
    const movedFrom =
        movedFromKey === null ? undefined : roomByKey.get(movedFromKey);
    const stayMove = timelineDrag.stayMove;
    const stayMovedFromKey = stayMove
        ? rowOnNight(stayMove.stay, stayMove.stay.arrivalDate)
        : null;
    /**
     * A click opens the peek sheet. With `reservations.view` it waits a moment, so a double click can open the
     * reservation instead. A keyboard click or a touch tap (`now`) never waits. A drag drops the waiting click.
     */
    const openStay = (unitId: number, now: boolean) => {
        if (timelineDrag.isClickAfterDrop()) {
            return;
        }

        if (now || !canViewReservations) {
            stayClicks.cancel();
            onOpenStay(unitId);

            return;
        }

        stayClicks.click(() => onOpenStay(unitId));
    };
    const openReservation = (reservationId: number) =>
        stayClicks.doubleClick(() =>
            router.visit(reservationShow.url({ reservation: reservationId })),
        );
    const showsPrices = priceInGroups || pinnedType !== null;
    // Rates are on, but the rooms on screen are of several room types, so no price is right for all of them.
    const ratesHint =
        hasRates && mixesRoomTypes(visible.rooms, filters.groupBy);

    return (
        <DndContext
            sensors={timelineDrag.sensors}
            onDragStart={(event) => {
                stayClicks.cancel();
                timelineDrag.onDragStart(event);
                edgeDrag.onDragStart(event);
            }}
            onDragEnd={(event) => {
                timelineDrag.onDragEnd(event);
                edgeDrag.onDragEnd();
            }}
            onDragCancel={() => {
                timelineDrag.onDragCancel();
                edgeDrag.onDragCancel();
            }}
        >
            <DateGrid
                ref={gridRef}
                fill
                stickyGroups
                animateRows
                pinKey={pinKey}
                renderAfter={renderAfterDates}
                aria-label="Timeline View"
                className="rounded-none border-x-0"
                labelWidth={LABEL_WIDTH}
                columnWidth={COLUMN_WIDTH}
                groupHeight={GROUP_HEIGHT}
                footerHeight={occupancyHeight}
                rows={rows}
                rowClassName={(row) =>
                    row.kind === 'row' && row.sameUnitBelow
                        ? 'border-dashed'
                        : undefined
                }
                columns={columns}
                rowHeight={ROW_HEIGHT}
                renderLabel={(row) =>
                    row.kind === 'group' ? (
                        <GroupLabel row={row} onToggle={toggle} />
                    ) : 'tally' in row ? (
                        <FoldLabel
                            fold={row.tally}
                            onToggle={toggle}
                            {...labelOptions}
                        />
                    ) : row.fold ? (
                        <FoldLabel
                            fold={row.fold}
                            room={row.room ?? undefined}
                            onToggle={toggle}
                            {...labelOptions}
                        />
                    ) : row.bedOnly && row.room ? (
                        <BedOnlyLabel
                            room={row.room}
                            showStatus={showRoomStatus}
                        />
                    ) : 'ratePlan' in row ? (
                        <RatePlanRowLabel
                            ratePlanName={row.ratePlan.ratePlanName}
                            roomTypeName={row.ratePlan.roomTypeName}
                            derived={row.ratePlan.derived}
                            currencyCode={currency?.code ?? null}
                        />
                    ) : row.facility ? (
                        <FacilityLabel
                            facility={row.facility}
                            layout={layout}
                        />
                    ) : row.room === null ? (
                        <LaneLabel lane={row.lane} layout={layout} />
                    ) : (
                        <RoomLabel room={row.room} {...labelOptions} />
                    )
                }
                renderCell={(row, column) =>
                    'ratePlan' in row ? (
                        priceCell(
                            row.ratePlan.roomTypeId,
                            row.ratePlan.roomTypeName,
                            column.date,
                            row.ratePlan.ratePlanId,
                            row.key,
                        )
                    ) : 'tally' in row ? (
                        <CountCell
                            night={counts
                                .get(row.tally.unitKey)
                                ?.at(dateIndex.get(column.date) ?? -1)}
                            value={cellValue}
                        />
                    ) : row.kind === 'row' && row.facility ? (
                        <FacilityDayCell
                            facility={row.facility}
                            date={column.date}
                            view={facilityCellView(
                                row.facility,
                                facilityCellMap.get(
                                    facilityCellKey(
                                        row.facility.id,
                                        column.date,
                                    ),
                                ),
                            )}
                            value={cellValue}
                            night={counts
                                .get(facilityUnitKey(row.facility.id))
                                ?.at(dateIndex.get(column.date) ?? -1)}
                            onBook={onBookFacility}
                            onViewDay={onViewFacilityDay}
                        />
                    ) : row.kind === 'row' &&
                      row.room !== null &&
                      column.date < window.businessDate ? (
                        <span
                            aria-hidden
                            className="pointer-events-none absolute inset-0 bg-muted/50"
                        />
                    ) : row.kind === 'row' && row.room !== null ? (
                        actionsFor(row.key, column.date).length > 0 && (
                            <PickCell
                                label={`${cellLabel(actionsFor(row.key, column.date))}, ${cellName(row.room)}, ${dayLabel(column.date)}`}
                                onPress={(event) => {
                                    const box =
                                        event.currentTarget.getBoundingClientRect();

                                    setPick(
                                        startPick(
                                            rowIndexOf.get(row.key) ?? -1,
                                            column.date,
                                            { left: box.left, top: box.top },
                                        ),
                                    );
                                }}
                                onMove={movePick}
                                onRelease={() => pick && finishPick(pick)}
                                onCancel={() => setPick(null)}
                                onTap={() => {
                                    const tapped = startPick(
                                        rowIndexOf.get(row.key) ?? -1,
                                        column.date,
                                        { left: 0, top: 0 },
                                    );

                                    if (tapped) {
                                        finishPick(tapped);
                                    }
                                }}
                            />
                        )
                    ) : null
                }
                renderRowOverlay={(row, { labelWidth, columnWidth }) =>
                    row.kind === 'row' &&
                    !row.facility &&
                    !('ratePlan' in row) &&
                    !('tally' in row) && (
                        <>
                            {drag?.targets &&
                                drag.shift === 0 &&
                                !rowTakesDrop(
                                    drag.stay,
                                    drag.nights,
                                    row.key,
                                    drag.targets,
                                ) && (
                                    <div
                                        aria-hidden
                                        className="absolute inset-y-0 right-0 bg-background/70"
                                        style={{ left: labelWidth }}
                                    />
                                )}
                            {pick?.nights.rowKeys.includes(row.key) && (
                                <PickOutline
                                    pick={pick}
                                    first={pick.nights.rowKeys[0] === row.key}
                                    dates={dates}
                                    labelWidth={labelWidth}
                                    columnWidth={columnWidth}
                                >
                                    {pick.released &&
                                        pick.nights.rowKeys[0] === row.key && (
                                            <PickMenu
                                                title={pickLabel(
                                                    pick.rooms,
                                                    pick.nights,
                                                )}
                                                actions={actionsOf(pick)}
                                                onAction={(action) =>
                                                    runAction(action, pick)
                                                }
                                                onClose={() => setPick(null)}
                                            />
                                        )}
                                </PickOutline>
                            )}
                            {dropBar?.rowKey === row.key && (
                                <div
                                    aria-hidden
                                    className="absolute inset-y-1 rounded-sm border-2 border-dashed border-ring bg-ring/10"
                                    style={barBox(
                                        dropBar,
                                        labelWidth,
                                        columnWidth,
                                    )}
                                />
                            )}
                            {bars.blockBars
                                .filter(({ bar }) => bar.rowKey === row.key)
                                .map(({ bar, block }) => (
                                    <BlockBar
                                        key={bar.id}
                                        bar={bar}
                                        block={block}
                                        room={roomByKey.get(bar.rowKey)}
                                        reason={block?.reasonLabel ?? 'Blocked'}
                                        labelWidth={labelWidth}
                                        columnWidth={columnWidth}
                                        dragging={unblock.dragging}
                                        pick={
                                            unblock.enabled && block
                                                ? {
                                                      onPress: (event) =>
                                                          unblock.press(
                                                              block,
                                                              bar,
                                                              event,
                                                          ),
                                                      onMove: unblock.move,
                                                      onRelease:
                                                          unblock.release,
                                                      onCancel: unblock.cancel,
                                                      onTap: () =>
                                                          unblock.tap(block),
                                                  }
                                                : undefined
                                        }
                                    />
                                ))}
                            {bars.stayBars
                                .filter(({ bar }) => bar.rowKey === row.key)
                                .map(({ bar, stay }) =>
                                    stay ? (
                                        <StayBar
                                            key={bar.id}
                                            stay={stay}
                                            room={roomByKey.get(bar.rowKey)}
                                            bar={bar}
                                            dates={dates}
                                            labelWidth={labelWidth}
                                            columnWidth={columnWidth}
                                            oneLine={layout === 'compact'}
                                            highlighted={
                                                drag?.swapUnitId ===
                                                    stay.unitId ||
                                                (hoveredReservation !== null &&
                                                    stay.groupName !== null &&
                                                    stay.reservationId ===
                                                        hoveredReservation)
                                            }
                                            canDrag={timelineDrag.canDrag(stay)}
                                            handles={edgeDrag.handlesFor(
                                                stay,
                                                bar,
                                            )}
                                            onHover={setHoveredReservation}
                                            onOpen={openStay}
                                            onOpenReservation={
                                                canViewReservations
                                                    ? openReservation
                                                    : undefined
                                            }
                                        />
                                    ) : null,
                                )}
                            {bars.markers
                                .filter((marker) => marker.rowKey === row.key)
                                .map((marker) => (
                                    <DayUseBar
                                        key={marker.id}
                                        marker={marker}
                                        room={roomByKey.get(marker.rowKey)}
                                        labelWidth={labelWidth}
                                        columnWidth={columnWidth}
                                        canViewReservations={
                                            canViewReservations
                                        }
                                    />
                                ))}
                            {unblock.outlines
                                .filter((outline) => outline.rowKey === row.key)
                                .map((outline) => (
                                    <UnblockOutlineBox
                                        key={`${outline.rowKey}|${outline.firstNight}`}
                                        outline={outline}
                                        label={
                                            unblock.outlines[0] === outline
                                                ? unblockLabel(
                                                      unblock.label,
                                                      visible.rooms,
                                                  )
                                                : null
                                        }
                                        dates={dates}
                                        labelWidth={labelWidth}
                                        columnWidth={columnWidth}
                                    />
                                ))}
                        </>
                    )
                }
                renderCorner={
                    (showsPrices || ratesHint) &&
                    onRateChoiceChange &&
                    choice.ratePlanId !== null &&
                    screen !== 'phone'
                        ? () => (
                              <RatePlanMenu
                                  plans={planChoices(rates)}
                                  ratePlanIds={choice.ratePlanIds}
                                  currencyCode={currency?.code ?? null}
                                  onTogglePlan={(ratePlanId) =>
                                      onRateChoiceChange(
                                          togglePlan(rates, choice, ratePlanId),
                                      )
                                  }
                                  disabledReason={
                                      ratesHint
                                          ? MIXED_ROOM_TYPES_HINT
                                          : undefined
                                  }
                              />
                          )
                        : undefined
                }
                pinnedHeight={
                    (occupancyOnTop ? occupancyHeight : 0) +
                    (pinnedRate ? PINNED_RATE_HEIGHT : 0)
                }
                renderPinnedLabel={
                    occupancyOnTop || pinnedRate
                        ? () => (
                              <div className="-mx-3 flex h-full min-w-0 flex-1 flex-col divide-y divide-grid-line">
                                  {occupancyOnTop && (
                                      <div
                                          className="flex min-h-0 items-center px-3"
                                          style={{ height: occupancyHeight }}
                                      >
                                          <InventoryLabels
                                              kinds={inventory}
                                              layout={layout}
                                              slim={slim}
                                          />
                                      </div>
                                  )}
                                  {pinnedRate && (
                                      <div className="flex min-h-0 flex-1 items-center px-3">
                                          <NightlyRateLabel
                                              currencyCode={
                                                  currency?.code ?? null
                                              }
                                              roomTypeName={
                                                  pinnedRate.roomTypeName
                                              }
                                              planName={planName}
                                          />
                                      </div>
                                  )}
                              </div>
                          )
                        : undefined
                }
                renderPinnedCell={
                    occupancyOnTop || pinnedRate
                        ? (column) => (
                              <div className="flex h-full flex-col divide-y divide-grid-line">
                                  {occupancyOnTop && (
                                      <div
                                          className="min-h-0"
                                          style={{ height: occupancyHeight }}
                                      >
                                          {occupancyCell(column.date)}
                                      </div>
                                  )}
                                  {pinnedRate && (
                                      <div className="min-h-0 flex-1">
                                          {priceCell(
                                              pinnedRate.roomTypeId,
                                              pinnedRate.roomTypeName,
                                              column.date,
                                          )}
                                      </div>
                                  )}
                              </div>
                          )
                        : undefined
                }
                renderGroupCell={
                    numbers || priceInGroups
                        ? (row, column) => {
                              const price =
                                  priceInGroups &&
                                  !severalPlans &&
                                  row.kind === 'group' &&
                                  row.roomTypeId !== null
                                      ? priceCell(
                                            row.roomTypeId,
                                            row.title,
                                            column.date,
                                        )
                                      : null;
                              const total =
                                  numbers && row.kind === 'group'
                                      ? totals
                                            .get(row.groupKey)
                                            ?.at(
                                                dateIndex.get(column.date) ??
                                                    -1,
                                            )
                                      : undefined;

                              if (!total) {
                                  return price;
                              }

                              // The heading total on top, with the price under it when both show.
                              return price ? (
                                  <div className="flex h-full flex-col">
                                      <div className="min-h-0 flex-1">
                                          <CountCell
                                              night={total}
                                              value={cellValue}
                                              strong
                                          />
                                      </div>
                                      <div className="min-h-0 flex-1 text-xs">
                                          {price}
                                      </div>
                                  </div>
                              ) : (
                                  <CountCell
                                      night={total}
                                      value={cellValue}
                                      strong
                                  />
                              );
                          }
                        : undefined
                }
                renderFooterLabel={() => (
                    <InventoryLabels
                        kinds={inventory}
                        layout={layout}
                        slim={slim}
                    />
                )}
                renderFooterCell={
                    occupancyOnTop
                        ? undefined
                        : (column) => occupancyCell(column.date)
                }
            />
            <DragOverlay
                modifiers={drag?.verticalOnly ? [lockToVerticalAxis] : []}
                dropAnimation={null}
            >
                {drag && (
                    <div className="flex size-full items-center gap-1 truncate border-y border-l-4 border-ring bg-background px-2 text-xs shadow-md">
                        {drag.swapUnitId !== null && (
                            <ArrowLeftRight
                                aria-hidden
                                className="size-3 shrink-0"
                            />
                        )}
                        {drag.swapUnitId !== null
                            ? `Swap with ${stays.find((stay) => stay.unitId === drag.swapUnitId)?.guestLabel ?? 'this guest'}`
                            : (drag.stay.guestLabel ?? 'No guest named')}
                    </div>
                )}
            </DragOverlay>
            {timelineDrag.swap && (
                <SwapRoomDialog
                    open
                    onOpenChange={(open) => !open && timelineDrag.closeSwap()}
                    reservationId={timelineDrag.swap.stay.reservationId}
                    unit={{
                        id: timelineDrag.swap.stay.unitId,
                        roomType:
                            rooms.find(
                                (room) =>
                                    room.roomTypeId ===
                                    timelineDrag.swap?.stay.roomTypeId,
                            )?.roomTypeName ?? '',
                        primaryGuest: timelineDrag.swap.stay.guestLabel,
                        arrival: timelineDrag.swap.stay.arrivalDate,
                        departure: timelineDrag.swap.stay.departureDate,
                    }}
                    initialOtherUnitId={timelineDrag.swap.otherUnitId}
                />
            )}
            <TimelineMoveDialog
                move={move}
                target={move ? roomByKey.get(move.drop.rowKey) : undefined}
                current={movedFrom}
                businessDate={window.businessDate}
                onClose={timelineDrag.closeMove}
            />
            <TimelineMoveStayDialog
                change={stayMove}
                target={stayMove ? roomByKey.get(stayMove.rowKey) : undefined}
                current={
                    stayMovedFromKey === null
                        ? undefined
                        : roomByKey.get(stayMovedFromKey)
                }
                currency={currency}
                canOverrideRestrictions={canOverrideRestrictions}
                onClose={timelineDrag.closeStayMove}
            />
            <UnblockDialog
                request={unblock.request}
                rooms={visible.rooms}
                today={window.today}
                onClose={unblock.close}
            />
            <TimelineDatesDialog
                change={edgeDrag.change}
                currency={currency}
                canWaiveFees={canWaiveFees}
                canOverrideRestrictions={canOverrideRestrictions}
                onClose={edgeDrag.closeChange}
            />
        </DndContext>
    );
}

/** What a screen reader hears for an empty cell: its one action, or "Actions" when the menu will open. */
function cellLabel(actions: CellAction[]): string {
    if (actions.length > 1) {
        return 'Actions';
    }

    return actions[0] === 'booking' ? 'New booking' : 'Block room';
}

/**
 * The dashed outline of picked nights in one row of the pick. In the first row, while the drag goes on, it carries the
 * pick's label; once released it holds the cell menu, which shows the label as its title.
 */
function PickOutline({
    pick,
    first,
    dates,
    labelWidth,
    columnWidth,
    children,
}: {
    pick: Pick;
    first: boolean;
    dates: string[];
    labelWidth: number;
    columnWidth: number;
    children?: ReactNode;
}) {
    const start = dates.indexOf(pick.nights.firstNight);
    const span = dates.indexOf(pick.nights.lastNight) - start + 1;

    return (
        <div
            aria-hidden={!pick.released}
            className="absolute inset-y-1 rounded-sm border-2 border-dashed border-ring bg-ring/10"
            style={{
                left: labelWidth + start * columnWidth,
                width: span * columnWidth,
            }}
        >
            {first && !pick.released && (
                <span className="absolute top-1/2 left-1 -translate-y-1/2 rounded-sm bg-background px-1 text-xs whitespace-nowrap shadow-sm">
                    {pickLabel(pick.rooms, pick.nights)}
                </span>
            )}
            {children}
        </div>
    );
}

/**
 * The label on the first Unblock outline: "203 · Unblock 29 – 30 Oct · 2 nights" (both nights included, as the Unblock
 * Dialog and the Room blocks page read a block), or "Unblock 3 blocks".
 */
function unblockLabel(
    request: ReturnType<typeof useUnblockPick>['label'],
    rooms: Room[],
): string | null {
    if (request === null) {
        return null;
    }

    if (request.kind === 'many') {
        return `Unblock ${request.blocks.length} blocks`;
    }

    const row =
        request.block.bedId === null
            ? rooms.find((room) => room.roomId === request.block.roomId)
            : rooms.find((room) => room.bedId === request.block.bedId);

    if (!row) {
        return null;
    }

    // A whole-room block on a dorm is named by its room, not by the bed row it was found on.
    const place = request.block.bedId === null ? { ...row, bedId: null } : row;
    const name = place.bedId === null ? place.roomNumber : placeLabel(place);
    const nights = nightsIn(request.nights);

    return `${name} · Unblock ${nightsRange(request.nights)} · ${nights} ${nights === 1 ? 'night' : 'nights'}`;
}

/** A dashed outline of nights to unblock in one row, drawn over the block bar, with the label on the first one. */
function UnblockOutlineBox({
    outline,
    label,
    dates,
    labelWidth,
    columnWidth,
}: {
    outline: UnblockOutline;
    label: string | null;
    dates: string[];
    labelWidth: number;
    columnWidth: number;
}) {
    const bar = projectBars([{ id: 'unblock', ...outline }], dates)[0];

    if (!bar) {
        return null;
    }

    return (
        <div
            aria-hidden
            className="pointer-events-none absolute inset-y-1 rounded-sm border-2 border-dashed border-ring bg-ring/10"
            style={barBox(bar, labelWidth, columnWidth)}
        >
            {label && (
                <span className="absolute top-1/2 left-1 -translate-y-1/2 rounded-sm bg-background px-1 text-xs whitespace-nowrap shadow-sm">
                    {label}
                </span>
            )}
        </div>
    );
}
