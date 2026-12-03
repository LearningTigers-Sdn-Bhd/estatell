type Room = App.Data.StayView.RoomRowData;

/** How tall the Timeline rows are: Normal, two-line labels and bars, or Compact, one line each. */
export type TimelineLayout = 'normal' | 'compact';

export const LAYOUT_OPTIONS: { value: TimelineLayout; label: string }[] = [
    { value: 'normal', label: 'Normal' },
    { value: 'compact', label: 'Compact' },
];

/** Where the occupancy rows stay while the rooms scroll: under the dates, or at the bottom. */
export type OccupancyPosition = 'top' | 'bottom';

export const OCCUPANCY_POSITION_OPTIONS: {
    value: OccupancyPosition;
    label: string;
}[] = [
    { value: 'top', label: 'Top' },
    { value: 'bottom', label: 'Bottom' },
];

/** The two parts of a row label: the name, and the muted text under it (Normal) or beside it (Compact). */
export type RowLabelText = { title: string; detail: string | null };

/**
 * The words of a room or bed row label. Normal keeps the type under the name. Compact puts it on the same line, and
 * leaves it out under Group by Room type, where the heading already names it. A bed in Compact shows its dorm number.
 */
export function roomLabelText(
    room: Pick<Room, 'bedId' | 'label' | 'roomNumber' | 'roomTypeName'>,
    groupBy: App.Enums.StayViewGrouping,
    layout: TimelineLayout,
): RowLabelText {
    const isBed = room.bedId !== null;
    const title = isBed ? `Bed ${room.label}` : room.label;

    if (layout === 'normal') {
        return {
            title,
            detail: isBed
                ? `${room.roomNumber} · ${room.roomTypeName}`
                : room.roomTypeName,
        };
    }

    if (groupBy === 'room_type') {
        return { title, detail: null };
    }

    return { title, detail: isBed ? room.roomNumber : room.roomTypeName };
}

/** The room type under a folding row's name: kept in Normal, left out in Compact under Group by Room type. */
export function foldDetail(
    detail: string,
    groupBy: App.Enums.StayViewGrouping,
    layout: TimelineLayout,
): string | null {
    return layout === 'compact' && groupBy === 'room_type' ? null : detail;
}
