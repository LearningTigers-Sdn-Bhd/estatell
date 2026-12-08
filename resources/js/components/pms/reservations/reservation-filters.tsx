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
import { FilterMenu, FilterMenuTrigger } from '@/components/pms/filter-menu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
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
    ReservationFilters,
    ReservationView,
    ViewDefaults,
} from './reservation-query';
import { ReservationSortMenu } from './reservation-sort-menu';
import type { SortOption } from './reservation-sort-menu';
import { useReservationFiltersOpen } from './use-reservation-filters-open';

type StatusOption = App.Data.Reservations.ReservationStatusCountData;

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
            <FilterMenuTrigger
                label="Status"
                value={
                    value.length > 1
                        ? undefined
                        : (options.find((option) => option.value === value[0])
                              ?.label ?? 'All')
                }
                count={value.length > 1 ? value.length : undefined}
            />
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
 * The toolbar: the Cards or List switch, search, the Filters toggle, the Sort menu, **Fields** (`onEditFields`) and the
 * Export menu. Under it the filter row slides open and closed: Status, source, remarks, stay dates and Reset. The toggle
 * counts the filters set in the row (`activeFilterCount`), and the open row is remembered in this browser.
 * `statusOptions` null hides Status (every rule but All). The dates have a quick list beside the calendar; Arrivals and
 * Departures views (`movementDate`) pick one day. The count and Reset compare with the open view's values (`defaults`);
 * Reset shows while the screen differs from them, and **Save view** (`onSave`) while something a view can keep
 * does. Both stay in sight when the row is closed. Search, Status, source, remarks, stay and sort run on the server
 * through `onChange`. The Cards or List switch makes no request.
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
    onSave,
    saving = false,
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
    /** Saves the screen to the open view. Left out for staff without `settings.manage`. */
    onSave?: () => void;
    /** The save is running. */
    saving?: boolean;
    /** Opens the Fields sheet. Left out for staff without `settings.manage`. */
    onEditFields?: () => void;
    /** The Export menu, after Fields. */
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

    const differs = differsFromView(
        filters,
        sort,
        defaults,
        movementDate !== null,
    );
    const canSave = canSaveDates(filters, businessDate, movementDate);
    const actions = (differs || filters.search !== '') && (
        <div className="ml-auto flex flex-wrap items-center justify-end gap-2">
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
        <Collapsible open={open} onOpenChange={setOpen}>
            <FilterBar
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
                            Cards
                        </ToggleGroupItem>
                        <ToggleGroupItem value="list" aria-label="List">
                            <List />
                            List
                        </ToggleGroupItem>
                    </ToggleGroup>
                }
            >
                <CollapsibleTrigger
                    render={<Button type="button" variant="outline" />}
                >
                    {open ? <FunnelX aria-hidden /> : <Funnel aria-hidden />}
                    Filters
                    {count > 0 && <Badge variant="secondary">{count}</Badge>}
                </CollapsibleTrigger>
                <ReservationSortMenu
                    sort={sort}
                    sorts={sorts}
                    onSortChange={onSortChange}
                />
                {onEditFields && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={onEditFields}
                    >
                        <Columns3 data-icon="inline-start" />
                        Fields
                    </Button>
                )}
                {exportMenu}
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
                    <FilterMenu
                        label="Source"
                        options={[
                            { value: '', label: 'All' },
                            ...sourceSelectOptions(sources),
                        ]}
                        value={filters.source}
                        onValueChange={(source) => onChange({ source })}
                    />
                    <FilterMenu
                        label="Remarks"
                        options={[{ value: '', label: 'All' }, ...remarkKinds]}
                        value={filters.remark}
                        onValueChange={(remark) => onChange({ remark })}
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
                            className="w-80 max-w-full"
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
                            className="w-44"
                        />
                    )}
                    {open && actions}
                </div>
            </CollapsibleContent>
            {!open && actions && <div className="flex pt-2">{actions}</div>}
        </Collapsible>
    );
}
