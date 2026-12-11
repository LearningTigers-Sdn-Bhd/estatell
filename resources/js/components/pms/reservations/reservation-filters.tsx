import {
    Columns3,
    Funnel,
    FunnelX,
    LayoutGrid,
    List,
    RotateCcw,
    Save,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { DatePicker } from '@/components/pms/date-picker';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import type { EnumOption } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import { FilterSearchMenu, FilterTickMenu } from '@/components/pms/filter-menu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';
import { sourceSelectOptions } from './booking-source-options';
import {
    canSaveDates,
    dayPresets,
    pickedDay,
    pickedStay,
    stayPresets,
} from './quick-dates';
import type { RelativeDates } from './quick-dates';
import { activeFilterCount, differsFromView } from './reservation-query';
import type {
    GroupingOption,
    ReservationFilters,
    ReservationGrouping,
    ReservationView,
    ViewDefaults,
} from './reservation-query';
import { ReservationGroupMenu } from './reservation-group-menu';
import { ReservationSortMenu } from './reservation-sort-menu';
import type { SortOption } from './reservation-sort-menu';
import { useReservationFiltersOpen } from './use-reservation-filters-open';

/** The options of the filters that list only what the property uses. */
export type ReservationFilterOptions = Record<
    'companies' | 'salesPeople' | 'marketSegments',
    EnumOption[]
>;

type StatusOption = App.Data.Reservations.ReservationStatusCountData;

/**
 * The toolbar, by its own width. Narrower than `@6xl` it has three rows: the Cards or List switch and search; the buttons; the
 * filters in even columns (four, or two on a phone). Wider, the first two share a row and the filters keep their own widths.
 *
 * It holds the Cards or List switch, search, the Filters toggle, the Sort and Group menus, **Fields** (`onEditFields`) and the
 * Export menu. Under it the filter row slides open and closed: Status, source, company, sales person, segment, remarks, stay dates
 * and Reset. The toggle
 * counts the filters set in the row (`activeFilterCount`), and the open row is remembered in this browser.
 * `statusOptions` null hides Status (every rule but All). The dates have a quick list beside the calendar; Arrivals and
 * Departures views (`movementDate`) pick one day. The count and Reset compare with the open view's values (`defaults`);
 * Reset shows while the screen differs from them, and **Save view** (`onSave`) while something a view can keep
 * does. Both stay in sight when the row is closed. Search, the filters and sort run on the server
 * through `onChange`. The Cards or List switch makes no request. `leadingFilters` starts the row (group mode's Property
 * menu). Source and Group hide while they have no options, as in group mode with every property listed.
 */
export function ReservationFiltersBar({
    filters,
    sort,
    sorts,
    groupBy,
    groupings,
    sources,
    filterOptions,
    remarkKinds,
    statusOptions,
    view,
    defaults,
    businessDate,
    movementDate,
    onChange,
    onSortChange,
    onGroupByChange,
    onViewChange,
    onReset,
    onSave,
    saving = false,
    onEditFields,
    exportMenu,
    leadingFilters,
}: {
    filters: ReservationFilters;
    sort: string;
    sorts: SortOption[];
    groupBy: ReservationGrouping;
    groupings: GroupingOption[];
    sources: App.Data.Reservations.BookingSourceOptionData[];
    /** A filter with no options and nothing ticked is hidden. */
    filterOptions: ReservationFilterOptions;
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
    onGroupByChange: (groupBy: ReservationGrouping) => void;
    onViewChange: (view: ReservationView) => void;
    onReset: () => void;
    /** Saves the screen to the open view. Left out for staff without `settings.manage`. */
    onSave?: () => void;
    /** The save is running. */
    saving?: boolean;
    /** Opens the Fields sheet. Left out for staff without `settings.manage`. */
    onEditFields?: () => void;
    /** The Export menu, after Fields. */
    exportMenu?: ReactNode;
    /** Menus at the start of the filter row. */
    leadingFilters?: ReactNode;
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

    const differs = differsFromView(
        filters,
        sort,
        defaults,
        movementDate !== null,
        groupBy,
    );
    const canSave = canSaveDates(filters, businessDate, movementDate);
    const actions = (differs || filters.search !== '') && (
        <div className="col-span-full ml-auto flex flex-wrap items-center justify-end gap-2">
            {onSave && differs && !canSave && (
                <span
                    id="save-view-hint"
                    className="text-sm text-muted-foreground"
                >
                    Pick a quick date to save
                </span>
            )}
            <Button type="button" variant="outline" onClick={onReset}>
                <RotateCcw data-icon="inline-start" />
                Reset
            </Button>
            {onSave && differs && (
                <Button
                    type="button"
                    disabled={!canSave || saving}
                    focusableWhenDisabled
                    aria-describedby={canSave ? undefined : 'save-view-hint'}
                    onClick={onSave}
                >
                    {saving ? (
                        <Spinner data-icon="inline-start" />
                    ) : (
                        <Save data-icon="inline-start" />
                    )}
                    Save view
                </Button>
            )}
        </div>
    );

    return (
        <Collapsible open={open} onOpenChange={setOpen} className="@container">
            <FilterBar
                childrenRow
                search={filters.search}
                onSearchChange={(search) => onChange({ search })}
                searchPlaceholder="Search reservations by ref, guest, phone or email"
                leading={
                    <ToggleGroup
                        variant="outline"
                        spacing={0}
                        aria-label="Layout"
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
                            <span className="max-sm:hidden">Cards</span>
                        </ToggleGroupItem>
                        <ToggleGroupItem value="list" aria-label="List">
                            <List />
                            <span className="max-sm:hidden">List</span>
                        </ToggleGroupItem>
                    </ToggleGroup>
                }
            >
                <CollapsibleTrigger
                    render={<Button type="button" variant="outline" />}
                >
                    {open ? (
                        <FunnelX
                            aria-hidden
                            className={cn(count > 0 && 'max-sm:hidden')}
                        />
                    ) : (
                        <Funnel
                            aria-hidden
                            className={cn(count > 0 && 'max-sm:hidden')}
                        />
                    )}
                    Filters
                    {count > 0 && <Badge variant="secondary">{count}</Badge>}
                </CollapsibleTrigger>
                <ReservationSortMenu
                    sort={sort}
                    sorts={sorts}
                    onSortChange={onSortChange}
                />
                {groupings.length > 0 && (
                    <ReservationGroupMenu
                        groupBy={groupBy}
                        groupings={groupings}
                        onGroupByChange={onGroupByChange}
                    />
                )}
                {onEditFields && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={onEditFields}
                    >
                        <Columns3 data-icon="inline-start" />
                        <span className="max-sm:sr-only">Fields</span>
                    </Button>
                )}
                {exportMenu}
            </FilterBar>
            <CollapsibleContent className="h-(--collapsible-panel-height) overflow-hidden transition-[height] duration-200 ease-out data-ending-style:h-0 data-starting-style:h-0 motion-reduce:transition-none">
                <div className="grid grid-cols-2 items-center gap-2 pt-2 @2xl:grid-cols-4 @6xl:flex @6xl:flex-wrap">
                    {leadingFilters}
                    {statusOptions !== null && (
                        <FilterTickMenu
                            label="Status"
                            options={statusOptions}
                            value={filters.statuses}
                            onChange={(statuses) => onChange({ statuses })}
                        />
                    )}
                    {(sources.length > 0 || filters.sources.length > 0) && (
                        <FilterTickMenu
                            label="Source"
                            options={sourceSelectOptions(sources)}
                            value={filters.sources}
                            onChange={(next) => onChange({ sources: next })}
                        />
                    )}
                    {(filterOptions.companies.length > 0 ||
                        filters.companies.length > 0) && (
                        <FilterSearchMenu
                            label="Company"
                            options={filterOptions.companies}
                            value={filters.companies}
                            onChange={(companies) => onChange({ companies })}
                        />
                    )}
                    {(filterOptions.salesPeople.length > 0 ||
                        filters.salesPeople.length > 0) && (
                        <FilterSearchMenu
                            label="Sales person"
                            options={filterOptions.salesPeople}
                            value={filters.salesPeople}
                            onChange={(salesPeople) =>
                                onChange({ salesPeople })
                            }
                        />
                    )}
                    {(filterOptions.marketSegments.length > 0 ||
                        filters.marketSegments.length > 0) && (
                        <FilterTickMenu
                            label="Segment"
                            countOnly
                            options={filterOptions.marketSegments}
                            value={filters.marketSegments}
                            onChange={(marketSegments) =>
                                onChange({ marketSegments })
                            }
                        />
                    )}
                    <FilterTickMenu
                        label="Remarks"
                        options={remarkKinds}
                        value={filters.remarks}
                        onChange={(remarks) => onChange({ remarks })}
                    />
                    {movementDate === null ? (
                        <DateRangePicker
                            openEnded
                            from={filters.stay.from ?? ''}
                            to={filters.stay.to ?? ''}
                            presets={stayPresets(businessDate)}
                            presetsLabel="Dates"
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
                            className={cn(
                                'w-full @6xl:w-auto @6xl:max-w-full',
                                filters.stay.from &&
                                    filters.stay.to &&
                                    'col-span-2',
                            )}
                        />
                    ) : (
                        <DatePicker
                            value={movementDate}
                            presets={dayPresets(businessDate)}
                            presetsLabel="Day"
                            onChange={(day) =>
                                onChange({
                                    day: pickedDay(day, businessDate, defaults),
                                })
                            }
                            className="w-full @6xl:w-44"
                        />
                    )}
                    {open && actions}
                </div>
            </CollapsibleContent>
            {!open && actions && <div className="flex pt-2">{actions}</div>}
        </Collapsible>
    );
}
