import { Funnel, FunnelX, ListFilter, Search } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { MultiCombobox } from '@/components/pms/multi-combobox';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

import { cn } from '@/lib/utils';
type Filters = App.Data.StayView.StayViewFiltersData;
type Option = { value: string; label: string };

/** Distinct options with a count of the rooms that use each. */
export function countedOptions(
    rooms: App.Data.StayView.RoomRowData[],
    pick: (room: App.Data.StayView.RoomRowData) => {
        id: number | null;
        name: string | null;
    },
): (Option & { description: string })[] {
    const counts = new Map<number, { label: string; count: number }>();

    for (const room of rooms) {
        const { id, name } = pick(room);

        if (id === null || name === null) {
            continue;
        }

        const entry = counts.get(id) ?? { label: name, count: 0 };

        entry.count += 1;
        counts.set(id, entry);
    }

    return [...counts].map(([id, entry]) => ({
        value: String(id),
        label: entry.label,
        description: `${entry.count} ${entry.count === 1 ? 'room' : 'rooms'}`,
    }));
}

/**
 * How many filters are set: each picked room group, room type and status, and one for a search with text. Group by and
 * the rate settings change how the grid looks, not which rooms show, so they are not counted.
 */
export function activeFilterCount(filters: Filters): number {
    return (
        filters.roomGroupIds.length +
        filters.roomTypeIds.length +
        filters.statuses.length +
        (filters.search.trim() === '' ? 0 : 1)
    );
}

/** The filters that narrow the rooms, set to show everything. Group by is kept. */
export function clearedFilters(filters: Filters): Filters {
    return {
        ...filters,
        roomGroupIds: [],
        roomTypeIds: [],
        statuses: [],
        search: '',
    };
}

/**
 * A button that opens the filters: search, room group, room type and status. The Timeline's view choices are in its
 * Settings sheet (`StayViewSettings`).
 * The Timeline puts it in the corner of the grid; the Room View passes no rate settings and a plain `className`.
 * Changes apply as they are made, since the filters only change the loaded data in the browser.
 */
export function StayViewFilters({
    rooms,
    filters,
    onFiltersChange,
    statusOptions,
    className = 'w-full justify-start bg-grid-header text-grid-header-foreground hover:bg-grid-hover',
    description = 'Choose which rooms and stays show on the timeline.',
}: {
    rooms: App.Data.StayView.RoomRowData[];
    filters: Filters;
    onFiltersChange: (filters: Filters) => void;
    statusOptions: Option[];
    /** The classes of the trigger button. */
    className?: string;
    description?: string;
}) {
    const count = activeFilterCount(filters);

    return (
        <Sheet>
            <SheetTrigger
                render={
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className={className}
                    />
                }
            >
                <FiltersLabel filters={filters} />
            </SheetTrigger>
            <SheetContent>
                <SheetHeader>
                    <SheetTitle>Filters</SheetTitle>
                    <SheetDescription>{description}</SheetDescription>
                </SheetHeader>
                <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4">
                    <StayViewFilterFields
                        rooms={rooms}
                        filters={filters}
                        onFiltersChange={onFiltersChange}
                        statusOptions={statusOptions}
                    />
                </div>
                <SheetFooter className="border-t bg-muted/50">
                    <SheetClose
                        render={<Button type="button" className="w-full" />}
                    >
                        Done
                    </SheetClose>
                    <Button
                        type="button"
                        variant="outline"
                        className="w-full"
                        disabled={count === 0}
                        onClick={() => onFiltersChange(clearedFilters(filters))}
                    >
                        Clear filters
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}

/** The Filters button's content: the icon, "Filters" and a badge with the number of filters set. */
export function FiltersLabel({
    filters,
    icon: Icon = ListFilter,
}: {
    filters: Filters;
    icon?: LucideIcon;
}) {
    const count = activeFilterCount(filters);

    return (
        <>
            <Icon aria-hidden />
            Filters
            {count > 0 && <Badge variant="secondary">{count}</Badge>}
        </>
    );
}

/**
 * The filter fields: Search, Room group, Room type and Status. Stacked with labels in the Room View's Filters sheet;
 * side by side in the Timeline's filter row, where the labels are for screen readers only and the placeholders show.
 * Changes apply as they are made, since the filters only change the loaded data in the browser.
 */
export function StayViewFilterFields({
    rooms,
    filters,
    onFiltersChange,
    statusOptions,
    inline = false,
}: {
    rooms: App.Data.StayView.RoomRowData[];
    filters: Filters;
    onFiltersChange: (filters: Filters) => void;
    statusOptions: Option[];
    /** Side by side, for the Timeline's filter row. */
    inline?: boolean;
}) {
    const fieldClass = cn('flex flex-col gap-2', inline && 'w-56');
    // In the row, Search takes the space left over.
    const searchClass = cn('flex flex-col gap-2', inline && 'min-w-56 flex-1');

    return (
        <>
            <div className={searchClass}>
                <Label htmlFor="stay-view-search">Search</Label>
                <div className="relative">
                    <Search
                        aria-hidden
                        className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="stay-view-search"
                        type="search"
                        placeholder="e.g. Ahmad or 201"
                        className="pl-8"
                        value={filters.search}
                        onChange={(event) =>
                            onFiltersChange({
                                ...filters,
                                search: event.target.value,
                            })
                        }
                    />
                </div>
            </div>
            <div className={fieldClass}>
                <Label htmlFor="stay-view-room-group">Room group</Label>
                <MultiCombobox
                    id="stay-view-room-group"
                    name="room_group_ids"
                    items={countedOptions(rooms, (room) => ({
                        id: room.roomGroupId,
                        name: room.roomGroupName,
                    }))}
                    value={filters.roomGroupIds.map(String)}
                    onValueChange={(value) =>
                        onFiltersChange({
                            ...filters,
                            roomGroupIds: value.map(Number),
                        })
                    }
                    placeholder="e.g. Left wing"
                    emptyLabel="No matching room groups."
                    summarize={inline}
                />
            </div>
            <div className={fieldClass}>
                <Label htmlFor="stay-view-room-type">Room type</Label>
                <MultiCombobox
                    id="stay-view-room-type"
                    name="room_type_ids"
                    items={countedOptions(rooms, (room) => ({
                        id: room.roomTypeId,
                        name: room.roomTypeName,
                    }))}
                    value={filters.roomTypeIds.map(String)}
                    onValueChange={(value) =>
                        onFiltersChange({
                            ...filters,
                            roomTypeIds: value.map(Number),
                        })
                    }
                    placeholder="e.g. Deluxe"
                    emptyLabel="No matching room types."
                    summarize={inline}
                />
            </div>
            <div className={fieldClass}>
                <Label htmlFor="stay-view-status">Status</Label>
                <MultiCombobox
                    id="stay-view-status"
                    name="statuses"
                    items={statusOptions}
                    value={filters.statuses}
                    onValueChange={(statuses) =>
                        onFiltersChange({ ...filters, statuses })
                    }
                    placeholder="e.g. Dirty"
                    emptyLabel="No matching statuses."
                    summarize={inline}
                />
            </div>
        </>
    );
}

/**
 * The Timeline's filter row under the toolbar: the filter fields side by side, Search taking the space left over, and
 * Clear filters once a filter is set. Each multi-select shows one "Selected (n)" badge. It slides open and closed (a
 * height transition, off for reduced motion) with the Filters toggle in the toolbar (a `CollapsibleTrigger` inside the same `Collapsible`).
 */
export function StayViewFilterRow({
    rooms,
    filters,
    onFiltersChange,
    statusOptions,
}: {
    rooms: App.Data.StayView.RoomRowData[];
    filters: Filters;
    onFiltersChange: (filters: Filters) => void;
    statusOptions: Option[];
}) {
    return (
        <CollapsibleContent className="h-(--collapsible-panel-height) overflow-hidden transition-[height] duration-200 ease-out data-ending-style:h-0 data-starting-style:h-0 motion-reduce:transition-none">
            <div className="flex flex-wrap items-end gap-2 pt-2">
                <StayViewFilterFields
                    rooms={rooms}
                    filters={filters}
                    onFiltersChange={onFiltersChange}
                    statusOptions={statusOptions}
                    inline
                />
                {activeFilterCount(filters) > 0 && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onFiltersChange(clearedFilters(filters))}
                    >
                        Clear filters
                    </Button>
                )}
            </div>
        </CollapsibleContent>
    );
}

/**
 * The Timeline's Filters toggle: opens and closes the filter row. The icon is a funnel while the row is closed and a
 * funnel with a cross while it is open. The badge counts the filters set.
 */
export function StayViewFiltersToggle({
    filters,
    open,
}: {
    filters: Filters;
    open: boolean;
}) {
    return (
        <CollapsibleTrigger render={<Button type="button" variant="outline" />}>
            <FiltersLabel filters={filters} icon={open ? FunnelX : Funnel} />
        </CollapsibleTrigger>
    );
}
