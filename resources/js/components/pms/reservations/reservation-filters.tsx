import { ChevronDown, Funnel, FunnelX, LayoutGrid, List } from 'lucide-react';
import type { ReactNode } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { sourceSelectOptions } from './booking-source-options';
import { dayPresets, pickedDay, pickedStay, stayPresets } from './quick-dates';
import type { RelativeDates } from './quick-dates';
import { activeFilterCount, canResetFilters } from './reservation-query';
import type {
    ReservationFilters,
    ReservationView,
    ViewDefaults,
} from './reservation-query';
import { ReservationViewMenu } from './reservation-view-menu';
import type { SortOption } from './reservation-view-menu';
import { useReservationFiltersOpen } from './use-reservation-filters-open';

type StatusOption = App.Data.Reservations.ReservationStatusCountData;

/** The Status button text: Status with nothing ticked, the one ticked status, or "Status · 2". */
function statusLabel(ticked: string[], options: StatusOption[]): string {
    if (ticked.length === 1) {
        return (
            options.find((option) => option.value === ticked[0])?.label ??
            'Status'
        );
    }

    return ticked.length > 1 ? `Status · ${ticked.length}` : 'Status';
}

/** Tick one or more statuses. The menu stays open while ticking, and each tick reloads the list. */
function StatusFilter({
    options,
    value,
    onChange,
}: {
    options: StatusOption[];
    value: string[];
    onChange: (statuses: string[]) => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={buttonVariants({ variant: 'outline' })}
                aria-label="Status"
            >
                {statusLabel(value, options)}
                <ChevronDown data-icon="inline-end" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-48">
                {options.map((option) => (
                    <DropdownMenuCheckboxItem
                        key={option.value}
                        checked={value.includes(option.value)}
                        onCheckedChange={(checked) =>
                            onChange(
                                options
                                    .map((item) => item.value)
                                    .filter((item) =>
                                        item === option.value
                                            ? checked
                                            : value.includes(item),
                                    ),
                            )
                        }
                    >
                        {option.label}
                        <span className="ml-auto text-muted-foreground tabular-nums">
                            {option.count}
                        </span>
                    </DropdownMenuCheckboxItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * The toolbar: search, the Filters toggle, the View menu (sort, and Fields… with `onEditFields`), the Export menu and the Cards or List switch. Under it the filter row
 * slides open and closed: Status, source, remarks, stay dates and Reset. The toggle counts the filters set in the row (`activeFilterCount`), and
 * the open row is remembered in this browser. `statusOptions` null hides Status (every rule but All). The dates
 * have a quick list beside the calendar; Arrivals and Departures views (`movementDate`) pick one day. The count and Reset compare with the open view's
 * values (`defaults`); Reset shows only while a filter differs from them. Search, Status, source, remarks, stay and sort run on the server through `onChange`. The view switch makes no
 * request.
 */
export function ReservationFiltersBar({
    filters,
    sort,
    sorts,
    sources,
    remarkKinds,
    statusOptions,
    view,
    defaults,
    businessDate,
    movementDate,
    onChange,
    onSortChange,
    onViewChange,
    onReset,
    onEditFields,
    exportMenu,
}: {
    filters: ReservationFilters;
    sort: string;
    sorts: SortOption[];
    sources: App.Data.Reservations.BookingSourceOptionData[];
    /** The Remarks filter options: the remark kinds. */
    remarkKinds: EnumOption[];
    statusOptions: StatusOption[] | null;
    view: ReservationView;
    /** The open view's values: the filter count and Reset compare with them. */
    defaults: ViewDefaults & RelativeDates;
    /** The business date, which the quick dates count from. */
    businessDate: string;
    /** The day of an Arrivals or Departures view, which has a day picker. Null shows the stay dates. */
    movementDate: string | null;
    onChange: (changes: Partial<ReservationFilters>) => void;
    onSortChange: (sort: string) => void;
    onViewChange: (view: ReservationView) => void;
    onReset: () => void;
    /** Opens the Fields sheet. Left out for staff without `settings.manage`. */
    onEditFields?: () => void;
    /** The Export menu, after the View menu. */
    exportMenu?: ReactNode;
}) {
    const [open, setOpen] = useReservationFiltersOpen();
    const count = activeFilterCount(
        filters,
        {
            status: statusOptions !== null,
            stay: movementDate === null,
        },
        defaults,
    );

    return (
        <Collapsible open={open} onOpenChange={setOpen}>
            <FilterBar
                search={filters.search}
                onSearchChange={(search) => onChange({ search })}
                searchPlaceholder="Search reservations by ref, guest, phone or email"
            >
                <CollapsibleTrigger
                    render={<Button type="button" variant="outline" />}
                >
                    {open ? <FunnelX aria-hidden /> : <Funnel aria-hidden />}
                    Filters
                    {count > 0 && <Badge variant="secondary">{count}</Badge>}
                </CollapsibleTrigger>
                <ReservationViewMenu
                    sort={sort}
                    sorts={sorts}
                    onSortChange={onSortChange}
                    onEditFields={onEditFields}
                />
                {exportMenu}
                <ToggleGroup
                    variant="outline"
                    spacing={0}
                    aria-label="View"
                    value={[view]}
                    onValueChange={(values) => {
                        const next = values[0];

                        if (next === 'cards' || next === 'list') {
                            onViewChange(next);
                        }
                    }}
                >
                    <ToggleGroupItem value="cards" aria-label="Cards">
                        <LayoutGrid />
                        Cards
                    </ToggleGroupItem>
                    <ToggleGroupItem value="list" aria-label="List">
                        <List />
                        List
                    </ToggleGroupItem>
                </ToggleGroup>
            </FilterBar>
            <CollapsibleContent className="h-(--collapsible-panel-height) overflow-hidden transition-[height] duration-200 ease-out data-ending-style:h-0 data-starting-style:h-0 motion-reduce:transition-none">
                <div className="flex flex-wrap items-center gap-2 pt-2">
                    {statusOptions !== null && (
                        <StatusFilter
                            options={statusOptions}
                            value={filters.statuses}
                            onChange={(statuses) => onChange({ statuses })}
                        />
                    )}
                    <EnumSelect
                        options={sourceSelectOptions(sources)}
                        value={filters.source}
                        onValueChange={(source) => onChange({ source })}
                        allLabel="All sources"
                        aria-label="Source"
                        className="w-40"
                    />
                    <EnumSelect
                        options={remarkKinds}
                        value={filters.remark}
                        onValueChange={(remark) => onChange({ remark })}
                        allLabel="All remarks"
                        aria-label="Remarks"
                        className="w-48"
                    />
                    {movementDate === null ? (
                        <DateRangePicker
                            openEnded
                            from={filters.stay.from ?? ''}
                            to={filters.stay.to ?? ''}
                            presets={stayPresets(businessDate)}
                            onChange={(from, to) =>
                                onChange({
                                    stay: pickedStay(
                                        from,
                                        to,
                                        businessDate,
                                        defaults,
                                    ),
                                })
                            }
                            placeholder="All dates"
                            unit="night"
                            months={2}
                            className="w-auto min-w-52"
                        />
                    ) : (
                        <DatePicker
                            value={movementDate}
                            presets={dayPresets(businessDate)}
                            onChange={(day) =>
                                onChange({
                                    day: pickedDay(day, businessDate, defaults),
                                })
                            }
                            className="w-auto"
                        />
                    )}
                    {canResetFilters(
                        filters,
                        defaults,
                        movementDate !== null,
                    ) && (
                        <Button type="button" variant="ghost" onClick={onReset}>
                            Reset
                        </Button>
                    )}
                </div>
            </CollapsibleContent>
        </Collapsible>
    );
}
