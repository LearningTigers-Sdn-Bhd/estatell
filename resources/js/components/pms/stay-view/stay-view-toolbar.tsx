import { Link, router } from '@inertiajs/react';
import {
    CalendarPlus,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { MultiCombobox } from '@/components/pms/multi-combobox';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Label } from '@/components/ui/label';
import { GroupingToggle } from './grouping-toggle';
import { StatusLegend } from './status-legend';
import {
    extendWindow,
    MAX_WINDOW_DAYS,
    shiftWindow,
    windowContains,
    windowFromToday,
    windowLength,
} from './stay-view-url';
import type { DateWindow } from './stay-view-url';

type Filters = App.Data.StayView.StayViewFiltersData;
type Option = { value: string; label: string };

/** The props a visit to another window needs, so the page keeps its state and reloads only the window's data. */
export const WINDOW_ONLY = {
    timeline: [
        'window',
        'rooms',
        'stays',
        'dayUses',
        'blocks',
        'rates',
        'facilities',
        'facilityCells',
    ],
    rooms: ['window', 'rooms', 'stays', 'blocks'],
};

/**
 * The top of the Timeline View and the Room View: the step arrows, the date range (one date on the Room View), Today
 * and the legend. A change of window asks the server for it and the neighbouring windows are prefetched.
 * The Room View adds the Show filter, the Filters button and Group by here. The Timeline adds its Filters toggle,
 * which opens the filter row under the toolbar, and on the right its Group by and Cell value menus and Settings.
 */
export function StayViewToolbar({
    window,
    today,
    filters,
    onFiltersChange,
    groupingOptions,
    hrefFor,
    onScrollToToday,
    view = 'timeline',
    showOptions,
    filtersButton,
    viewMenus,
    settingsButton,
    newMenu,
    fullScreenButton,
}: {
    window: DateWindow;
    today: string;
    filters: Filters;
    onFiltersChange: (filters: Filters) => void;
    groupingOptions: Option[];
    /** The URL of a window with the current filters. */
    hrefFor: (window: DateWindow) => string;
    onScrollToToday: () => void;
    /** The Room View shows one date, so its window has the same first and last date. */
    view?: 'timeline' | 'rooms';
    /** Room View only: the card states the Show filter offers. */
    showOptions?: Option[];
    /** The button that opens the filters: a Sheet on the Room View, the filter row on the Timeline. */
    filtersButton?: ReactNode;
    /** Timeline only: the Group by and Cell value menus, left of Settings. */
    viewMenus?: ReactNode;
    /** Timeline only: the button that opens its Settings sheet. With it, Group by leaves the left of the toolbar. */
    settingsButton?: ReactNode;
    /** Timeline only: the New menu, left of Full screen and at the right edge with it. */
    newMenu?: ReactNode;
    /** Timeline only: stays at the right edge while the toolbar scrolls sideways, so full screen can always be left. */
    fullScreenButton?: ReactNode;
}) {
    const [draft, setDraft] = useState(window);

    useEffect(
        () => setDraft({ from: window.from, to: window.to }),
        [window.from, window.to],
    );

    const visit = (target: DateWindow) =>
        router.get(
            hrefFor(target),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                only: WINDOW_ONLY[view],
            },
        );
    const link = (target: DateWindow) => ({
        href: hrefFor(target),
        prefetch: true,
        preserveState: true,
        preserveScroll: true,
        only: WINDOW_ONLY[view],
    });

    return (
        <div className="flex flex-nowrap items-center gap-2 overflow-x-auto *:shrink-0">
            <Link
                {...link(shiftWindow(window, -1))}
                aria-label="Previous dates"
                className={buttonVariants({ variant: 'outline', size: 'icon' })}
            >
                <ChevronLeft />
            </Link>
            {view === 'rooms' ? (
                <DatePicker
                    value={draft.from}
                    className="w-auto"
                    onChange={(date) => {
                        setDraft({ from: date, to: date });

                        if (date !== '') {
                            visit({ from: date, to: date });
                        }
                    }}
                />
            ) : (
                <DateRangePicker
                    from={draft.from}
                    to={draft.to}
                    maxDays={MAX_WINDOW_DAYS}
                    className="w-auto"
                    months={2}
                    onChange={(from, to) => {
                        setDraft({ from, to });

                        if (to > from) {
                            visit({ from, to });
                        }
                    }}
                />
            )}
            <Link
                {...link(shiftWindow(window, 1))}
                aria-label="Next dates"
                className={buttonVariants({ variant: 'outline', size: 'icon' })}
            >
                <ChevronRight />
            </Link>
            <Button
                type="button"
                variant="outline"
                onClick={() =>
                    windowContains(window, today)
                        ? onScrollToToday()
                        : visit(windowFromToday(today, window))
                }
            >
                Today
            </Button>
            {showOptions && (
                <div className="flex items-center gap-2">
                    <Label
                        htmlFor="stay-view-show"
                        className="text-muted-foreground"
                    >
                        Show
                    </Label>
                    <div className="w-64">
                        <MultiCombobox
                            id="stay-view-show"
                            name="show"
                            items={showOptions}
                            value={filters.show}
                            onValueChange={(show) =>
                                onFiltersChange({ ...filters, show })
                            }
                            placeholder="e.g. Arriving"
                            emptyLabel="No matching states."
                            maxChips={2}
                        />
                    </div>
                </div>
            )}
            {filtersButton}
            {settingsButton === undefined && (
                <div className="flex items-center gap-2">
                    <Label className="text-muted-foreground">Group by</Label>
                    <GroupingToggle
                        filters={filters}
                        onFiltersChange={onFiltersChange}
                        groupingOptions={groupingOptions}
                    />
                </div>
            )}
            <div className="ml-auto flex items-center gap-2">
                {viewMenus}
                {settingsButton}
                <StatusLegend />
            </div>
            {fullScreenButton && (
                <div className="sticky right-0 -ml-2 flex items-center gap-2 bg-background pl-2">
                    {newMenu}
                    {fullScreenButton}
                </div>
            )}
        </div>
    );
}

/** The choices of the Extend days menu. */
const EXTEND_DAYS = [7, 14, 21];

/**
 * The Timeline's **Extend days** menu after the last night, when the nights leave space on the right: 7, 14 or 21
 * days keeps the start and moves the end later. A choice that would pass the longest window is disabled, and the
 * menu hides once the window is that long.
 */
export function ExtendDaysMenu({
    window,
    hrefFor,
}: {
    window: DateWindow;
    hrefFor: (window: DateWindow) => string;
}) {
    const left = MAX_WINDOW_DAYS - windowLength(window);

    if (left <= 0) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={buttonVariants({ variant: 'outline', size: 'sm' })}
            >
                <CalendarPlus data-icon="inline-start" />
                Extend days
                <ChevronDown data-icon="inline-end" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                {EXTEND_DAYS.map((days) => {
                    const extended = extendWindow(window, days);

                    return days > left || extended === null ? (
                        <DropdownMenuItem key={days} disabled>
                            {days} days
                        </DropdownMenuItem>
                    ) : (
                        <DropdownMenuItem
                            key={days}
                            render={
                                <Link
                                    href={hrefFor(extended)}
                                    preserveState
                                    preserveScroll
                                    only={WINDOW_ONLY.timeline}
                                />
                            }
                        >
                            {days} days
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
