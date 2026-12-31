import type { GridRow } from '@/components/pms/grid/date-grid';

type RoomType = App.Data.Rates.RateCalendarRoomTypeData;
type Plan = App.Data.Rates.RateCalendarPlanData;
type Cell = App.Data.Rates.RateCalendarCellData;
type Availability = App.Data.Rates.RateCalendarAvailabilityData;

export type CalendarFilters = {
    /** A room type id as text, or "" for all. */
    roomTypeId: string;
    /** A rate plan id as text, or "" for all. */
    ratePlanId: string;
};

export type CalendarRow =
    | (GridRow & {
          kind: 'group';
          roomType: RoomType;
          /** How many plan rows the heading covers after filtering. */
          planCount: number;
          collapsed: boolean;
      })
    | (GridRow & { kind: 'row'; roomType: RoomType; plan: Plan });

/**
 * The grid rows: a heading for each room type, then a row for each of its plans. A room type with no plan
 * left after filtering is left out. The plan rows of a collapsed room type are left out, and its heading stays.
 */
export function buildRows(
    roomTypes: RoomType[],
    filters: CalendarFilters,
    collapsedIds: ReadonlySet<number> = new Set(),
): CalendarRow[] {
    return roomTypes.flatMap((roomType): CalendarRow[] => {
        if (
            filters.roomTypeId !== '' &&
            String(roomType.id) !== filters.roomTypeId
        ) {
            return [];
        }

        const plans = roomType.plans.filter(
            (plan) =>
                filters.ratePlanId === '' ||
                String(plan.id) === filters.ratePlanId,
        );

        if (plans.length === 0) {
            return [];
        }

        const collapsed = collapsedIds.has(roomType.id);

        return [
            {
                key: `group-${roomType.id}`,
                kind: 'group',
                roomType,
                planCount: plans.length,
                collapsed,
            },
            ...(collapsed
                ? []
                : plans.map((plan): CalendarRow => ({
                      key: `row-${roomType.id}-${plan.id}`,
                      kind: 'row',
                      roomType,
                      plan,
                  }))),
        ];
    });
}

/** A new set with the room type collapsed, or expanded when it was collapsed. */
export function toggleCollapsed(
    collapsedIds: ReadonlySet<number>,
    roomTypeId: number,
): Set<number> {
    const next = new Set(collapsedIds);

    if (!next.delete(roomTypeId)) {
        next.add(roomTypeId);
    }

    return next;
}

/**
 * The cells of a plan by date, so a lookup for each grid cell is cheap.
 */
export function indexCells(plan: Plan): Map<string, Cell> {
    return new Map(plan.cells.map((cell) => [cell.date, cell]));
}

/** The plans of every room type, once each, for the plan filter. */
export function planOptions(
    roomTypes: RoomType[],
): { value: string; label: string }[] {
    const seen = new Map<number, string>();

    roomTypes.forEach((roomType) =>
        roomType.plans.forEach((plan) => seen.set(plan.id, plan.name)),
    );

    return [...seen].map(([id, name]) => ({ value: String(id), label: name }));
}

export type CellFlag = 'stop-sell' | 'closed-arrival' | 'closed-departure';

/** The restriction flags of a cell in a fixed order. */
export function cellFlags(cell: Cell): CellFlag[] {
    const flags: CellFlag[] = [];

    if (cell.stopSell) {
        flags.push('stop-sell');
    }

    if (cell.closedToArrival) {
        flags.push('closed-arrival');
    }

    if (cell.closedToDeparture) {
        flags.push('closed-departure');
    }

    return flags;
}

/** The stay limits of a cell, such as "2 nights min", "5 nights max" or "2-5 nights". Null when it has none. */
export function stayLimit(cell: Cell): string | null {
    if (cell.minStay !== null && cell.maxStay !== null) {
        return `${cell.minStay}-${cell.maxStay} nights`;
    }

    if (cell.minStay !== null) {
        return `Min ${cell.minStay}`;
    }

    if (cell.maxStay !== null) {
        return `Max ${cell.maxStay}`;
    }

    return null;
}

export type CellMarker = {
    key: CellFlag | 'no-arrival' | 'stay-limit';
    /** Empty for stop sell, which is an icon. */
    text: string;
    /** The width it takes at `text-xs`, in pixels, rounded up. */
    width: number;
};

const MARKER_GAP = 2;
/** The width of "+1" to "+4". */
const MORE_WIDTH = 14;

/** The restrictions of a cell in the order they show under its price. */
function cellMarkers(cell: Cell): CellMarker[] {
    const markers: CellMarker[] = cellFlags(cell).map((key) =>
        key === 'stop-sell'
            ? { key, text: '', width: 12 }
            : {
                  key,
                  text: key === 'closed-arrival' ? 'CTA' : 'CTD',
                  width: 34,
              },
    );
    const limit = stayLimit(cell);

    if (cell.arrivalNotAllowed) {
        markers.push({ key: 'no-arrival', text: 'No arrival', width: 53 });
    }

    if (limit) {
        markers.push({
            key: 'stay-limit',
            text: limit,
            // "Min" and "Max" have wider letters than "nights".
            width: limit.length * (limit.endsWith('nights') ? 6 : 7),
        });
    }

    return markers;
}

/**
 * The restrictions that fit on one line of a cell, and how many do not. The cell shows those as "+2", so a restriction
 * is never cut off with no sign of it. The first one always shows.
 */
export function fitMarkers(
    cell: Cell,
    cellWidth: number,
): { shown: CellMarker[]; hidden: number } {
    const markers = cellMarkers(cell);
    // One pixel is the cell's border.
    const room = cellWidth - 1;
    let count = markers.length;

    while (count > 1) {
        const line = markers
            .slice(0, count)
            .reduce((sum, marker) => sum + marker.width + MARKER_GAP, 0);
        const needed =
            count === markers.length ? line - MARKER_GAP : line + MORE_WIDTH;

        if (needed <= room) {
            break;
        }

        count -= 1;
    }

    return { shown: markers.slice(0, count), hidden: markers.length - count };
}

type GuestPrice = App.Data.Rates.RateCalendarGuestPriceData;

/** Whether the price is for any number of guests. */
function isForAnyGuests({ minPax, maxPax }: GuestPrice): boolean {
    return (minPax ?? 1) === 1 && maxPax === null;
}

/** The guests a package price is for: "1 guest", "3–5 guests", "6 or more guests" or "Any number of guests". */
export function guestRangeLabel(price: GuestPrice): string {
    const min = price.minPax ?? 1;

    if (isForAnyGuests(price)) {
        return 'Any number of guests';
    }

    if (price.maxPax === null) {
        return `${min} or more guests`;
    }

    if (min === price.maxPax) {
        return min === 1 ? '1 guest' : `${min} guests`;
    }

    return `${min}–${price.maxPax} guests`;
}

/**
 * The small line under a package price: the guests it is for, and how many other guest prices the date has, for example
 * "2 guests +2". Null for a price for any number of guests, and for a plan that is not a package.
 */
export function guestNote(cell: Cell): string | null {
    const [first, ...others] = cell.guestPrices;

    if (!first || isForAnyGuests(first)) {
        return null;
    }

    const label =
        first.maxPax === null
            ? `${first.minPax}+ guests`
            : guestRangeLabel(first);

    return others.length === 0 ? label : `${label} +${others.length}`;
}

/** Every guest price of a package date, for the hover text. Null when there is no guest range to tell. */
export function guestPricesText(cell: Cell): string | null {
    return guestNote(cell) === null
        ? null
        : cell.guestPrices
              .map(
                  (price) =>
                      `${guestRangeLabel(price)} ${formatAmount(price.amount)}`,
              )
              .join(', ');
}

/** How many nights a package stay lasts, for example "2 nights". */
export function nightsLabel(nights: number): string {
    return `${nights} ${nights === 1 ? 'night' : 'nights'}`;
}

/**
 * The muted second line of a plan row: what it follows and what a package stay is. Inclusions have their own popover.
 * Null when the plan has nothing to add.
 */
export function planNote(plan: Plan): string | null {
    const parts = [
        plan.derived ? `Follows ${plan.followsName}` : null,
        plan.pricingBasis === 'package' && plan.fixedNights !== null
            ? `Package, ${nightsLabel(plan.fixedNights)}, ${plan.packageUnit === 'per_room' ? 'per room' : 'per adult'}`
            : null,
        plan.pricingBasis === 'day_use' ? 'Day use, priced by the hour' : null,
    ].filter((part): part is string => part !== null);

    return parts.length > 0 ? parts.join('. ') : null;
}

/** A price with no trailing ".00", for example "180" or "180.50". */
export function formatAmount(amount: string | null): string {
    if (amount === null) {
        return '';
    }

    const value = Number(amount);

    return value.toLocaleString('en-US', {
        minimumFractionDigits: Number.isInteger(value) ? 0 : 2,
        maximumFractionDigits: 2,
    });
}

/** The longest range the server accepts, counting both ends. */
export const MAX_RANGE_DAYS = 62;

export type RangePreset = 14 | 21 | 'month';

export type DateRange = { from: string; to: string };

function parseDate(date: string): Date {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function formatDate(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

/** A `Y-m-d` date moved by whole days, read as a calendar date so a time zone never shifts it. */
export function addDays(date: string, days: number): string {
    const value = parseDate(date);

    return formatDate(
        new Date(value.getFullYear(), value.getMonth(), value.getDate() + days),
    );
}

/** The number of dates in the range, counting both ends. */
export function rangeLength({ from, to }: DateRange): number {
    return (
        Math.round(
            (parseDate(to).getTime() - parseDate(from).getTime()) / 86_400_000,
        ) + 1
    );
}

/** Whether the range is one whole calendar month. */
export function isMonthRange({ from, to }: DateRange): boolean {
    const start = parseDate(from);

    return (
        from ===
            formatDate(new Date(start.getFullYear(), start.getMonth(), 1)) &&
        to ===
            formatDate(new Date(start.getFullYear(), start.getMonth() + 1, 0))
    );
}

/** Which preset the range is, or null for a custom range. */
export function activePreset(range: DateRange): RangePreset | null {
    if (isMonthRange(range)) {
        return 'month';
    }

    const length = rangeLength(range);

    return length === 14 || length === 21 ? length : null;
}

/** The range of a preset that starts at the date. Month is the whole month the date is in. */
export function presetRange(preset: RangePreset, from: string): DateRange {
    if (preset === 'month') {
        const start = parseDate(from);

        return {
            from: formatDate(
                new Date(start.getFullYear(), start.getMonth(), 1),
            ),
            to: formatDate(
                new Date(start.getFullYear(), start.getMonth() + 1, 0),
            ),
        };
    }

    return { from, to: addDays(from, preset - 1) };
}

/** The range one step back or forward: a month for a month range, otherwise its own length. */
export function shiftRange(range: DateRange, direction: 1 | -1): DateRange {
    if (isMonthRange(range)) {
        const start = parseDate(range.from);

        return presetRange(
            'month',
            formatDate(
                new Date(start.getFullYear(), start.getMonth() + direction, 1),
            ),
        );
    }

    const length = rangeLength(range);

    return {
        from: addDays(range.from, direction * length),
        to: addDays(range.to, direction * length),
    };
}

/** The range that starts today. A month range becomes this month, and other ranges keep their length. */
export function todayRange(today: string, range: DateRange): DateRange {
    if (isMonthRange(range)) {
        return presetRange('month', today);
    }

    return {
        from: today,
        to: addDays(today, Math.min(rangeLength(range), MAX_RANGE_DAYS) - 1),
    };
}

/** Whether the date is in the range, both ends included. */
export function rangeContains({ from, to }: DateRange, date: string): boolean {
    return date >= from && date <= to;
}

/** The availability of a room type by date, so a lookup for each grid cell is cheap. */
export function indexAvailability(
    roomType: RoomType,
): Map<string, Availability> {
    return new Map(roomType.availability.map((night) => [night.date, night]));
}

export type OccupancyDay = { sold: number; units: number; percent: number };

/** The sold and sellable units of a date over the room types, and the occupancy rate as a whole percent. */
export function occupancyOn(roomTypes: RoomType[], date: string): OccupancyDay {
    let sold = 0;
    let units = 0;

    roomTypes.forEach((roomType) => {
        const night = roomType.availability.find((item) => item.date === date);

        sold += night?.sold ?? 0;
        units += night?.units ?? 0;
    });

    return {
        sold,
        units,
        percent: units === 0 ? 0 : Math.round((sold / units) * 100),
    };
}

export type MarketSegment = {
    /** Every holiday and event on its days, in the order they are shown. The first one is on the row. */
    dates: App.Data.Rates.MarketDateData[];
    /** The index of its first day in the range, and how many days of the range it covers. */
    start: number;
    span: number;
    /** How many of its dates are not shown anywhere in the range. */
    hidden: number;
};

/**
 * Puts the holidays and events on one row. A day shows its shortest date, a public holiday first, so the holiday
 * interrupts the school break it falls in, and the break goes on after it.
 */
export function layoutMarketDates(
    marketDates: App.Data.Rates.MarketDateData[],
    dates: string[],
): MarketSegment[] {
    const length = (marketDate: App.Data.Rates.MarketDateData) =>
        Date.parse(marketDate.endsOn) - Date.parse(marketDate.startsOn);
    const isPublic = (marketDate: App.Data.Rates.MarketDateData) =>
        marketDate.source === 'malaysia_public_holidays';
    const shortestFirst = [...marketDates].sort(
        (a, b) =>
            length(a) - length(b) || Number(isPublic(b)) - Number(isPublic(a)),
    );
    const segments: Omit<MarketSegment, 'hidden'>[] = [];

    dates.forEach((date, index) => {
        const here = shortestFirst.filter(
            (item) => item.startsOn <= date && item.endsOn >= date,
        );

        if (here.length === 0) {
            return;
        }

        const last = segments.at(-1);

        if (last?.dates[0] === here[0] && last.start + last.span === index) {
            last.span++;
            last.dates = shortestFirst.filter(
                (item) => last.dates.includes(item) || here.includes(item),
            );
        } else {
            segments.push({ dates: here, start: index, span: 1 });
        }
    });

    const shown = new Set(segments.map((segment) => segment.dates[0]));

    return segments.map((segment) => ({
        ...segment,
        hidden: segment.dates.filter((item) => !shown.has(item)).length,
    }));
}

/**
 * The plans the range sheet lists for a room type, with their saved price on the first night. A Day use plan is priced
 * by the hour and edited on its own.
 */
export function rangePlansOf(roomType: RoomType | undefined, from: string) {
    return (roomType?.plans ?? [])
        .filter((plan) => plan.pricingBasis !== 'day_use')
        .map((plan) => ({
            id: plan.id,
            name: plan.name,
            derived: plan.derived,
            followsName: plan.followsName,
            pricingBasis: plan.pricingBasis,
            isPackage: plan.pricingBasis === 'package',
            firstPrice:
                plan.cells.find((cell) => cell.date === from)?.amount ?? null,
        }));
}
