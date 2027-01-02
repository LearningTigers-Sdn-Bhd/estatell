import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { Button, buttonVariants } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { calendar } from '@/routes/rates';
import {
    MAX_RANGE_DAYS,
    activePreset,
    presetRange,
    rangeContains,
    shiftRange,
    todayRange,
} from './calendar-model';
import type { CalendarFilters, DateRange, RangePreset } from './calendar-model';
import { RateCalendarLegend } from './rate-calendar-legend';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';

type Option = { value: string; label: string };

const PRESETS: { value: string; label: string }[] = [
    { value: '14', label: '14 days' },
    { value: '21', label: '21 days' },
    { value: 'month', label: 'Month' },
];

function toPreset(value: string): RangePreset {
    return value === 'month' ? 'month' : (Number(value) as 14 | 21);
}

/**
 * The top of the rate calendar page: Today, the step arrows, the date range picker, the range presets, the room
 * type and plan filters, and the legend. A change of range asks the server for it, and the neighbouring ranges are
 * prefetched. The filters change the loaded data in the browser.
 */
export function RateCalendarToolbar({
    range,
    today,
    onScrollToToday,
    roomTypeOptions,
    planOptions,
    filters,
    onFiltersChange,
    canManage,
    fullScreenButton,
}: {
    range: DateRange;
    today: string;
    onScrollToToday: () => void;
    roomTypeOptions: Option[];
    planOptions: Option[];
    filters: CalendarFilters;
    onFiltersChange: (filters: CalendarFilters) => void;
    canManage: boolean;
    /** Stays at the right edge while the toolbar scrolls sideways, so full screen can always be left. */
    fullScreenButton: ReactNode;
}) {
    const [draft, setDraft] = useState(range);

    useEffect(
        () => setDraft({ from: range.from, to: range.to }),
        [range.from, range.to],
    );

    const visit = (target: DateRange) =>
        router.get(
            calendar.url(undefined, { query: target }),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                only: ['calendar'],
            },
        );
    const link = (target: DateRange) => ({
        href: calendar.url(undefined, { query: target }),
        prefetch: true,
        preserveState: true,
        preserveScroll: true,
        only: ['calendar'],
    });
    const preset = activePreset(range);

    return (
        <div className="flex flex-nowrap items-center gap-2 overflow-x-auto *:shrink-0">
            <Link
                {...link(shiftRange(range, -1))}
                aria-label="Previous range"
                className={buttonVariants({
                    variant: 'outline',
                    size: 'icon',
                })}
            >
                <ChevronLeft />
            </Link>
            <DateRangePicker
                from={draft.from}
                to={draft.to}
                maxDays={MAX_RANGE_DAYS}
                className="w-auto"
                months={2}
                onChange={(from, to) => {
                    setDraft({ from, to });

                    if (to > from) {
                        visit({ from, to });
                    }
                }}
            />
            <Link
                {...link(shiftRange(range, 1))}
                aria-label="Next range"
                className={buttonVariants({
                    variant: 'outline',
                    size: 'icon',
                })}
            >
                <ChevronRight />
            </Link>
            <Button
                type="button"
                variant="outline"
                onClick={() =>
                    rangeContains(range, today)
                        ? onScrollToToday()
                        : visit(todayRange(today, range))
                }
            >
                Today
            </Button>
            <ToggleGroup
                variant="outline"
                spacing={0}
                aria-label="Range length"
                value={preset === null ? [] : [String(preset)]}
                onValueChange={(values) => {
                    if (values.length > 0) {
                        visit(presetRange(toPreset(values[0]), range.from));
                    }
                }}
            >
                {PRESETS.map((option) => (
                    <ToggleGroupItem key={option.value} value={option.value}>
                        {option.label}
                    </ToggleGroupItem>
                ))}
            </ToggleGroup>
            <SearchableSelect
                aria-label="Room type"
                placeholder="All room types"
                className="w-56"
                options={roomTypeOptions}
                value={filters.roomTypeId}
                onValueChange={(roomTypeId) =>
                    onFiltersChange({ ...filters, roomTypeId })
                }
            />
            <SearchableSelect
                aria-label="Rate plan"
                placeholder="All rate plans"
                className="w-72"
                options={planOptions}
                value={filters.ratePlanId}
                onValueChange={(ratePlanId) =>
                    onFiltersChange({ ...filters, ratePlanId })
                }
            />
            <div className="ml-auto flex items-center gap-2">
                <RateCalendarLegend canManage={canManage} />
            </div>
            <div className="sticky right-0 -ml-2 bg-background pl-2">
                {fullScreenButton}
            </div>
        </div>
    );
}
