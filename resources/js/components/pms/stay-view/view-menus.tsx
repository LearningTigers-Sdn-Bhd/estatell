import { ChartGantt, ChevronDown, DoorOpen, Users } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { CELL_VALUE_OPTIONS } from './cell-values';
import type { CellValue } from './cell-values';
import { GROUPING_ICONS } from './grouping-toggle';

type Filters = App.Data.StayView.StayViewFiltersData;
type Option = { value: string; label: string };

const CELL_VALUE_ICONS: Record<CellValue, LucideIcon> = {
    bars: ChartGantt,
    occupancy: Users,
    availability: DoorOpen,
};

/**
 * One Timeline toolbar menu: the trigger reads "{label}: {icon} {choice}" and the menu lists every choice with its
 * icon and a check on the current one.
 */
function ViewMenu({
    label,
    options,
    icons,
    value,
    onValueChange,
    note,
}: {
    label: string;
    options: Option[];
    icons: Record<string, LucideIcon>;
    value: string;
    onValueChange: (value: string) => void;
    /** A short hint under the choices. */
    note?: string;
}) {
    const current = options.find((option) => option.value === value);
    const CurrentIcon = icons[value];

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={buttonVariants({ variant: 'outline' })}
            >
                <span className="text-muted-foreground max-sm:sr-only">
                    {label}:
                </span>
                {CurrentIcon && <CurrentIcon aria-hidden />}
                {current?.label}
                <ChevronDown data-icon="inline-end" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
                <DropdownMenuRadioGroup
                    value={value}
                    onValueChange={(next) => onValueChange(next as string)}
                >
                    {options.map((option) => {
                        const Icon = icons[option.value];

                        return (
                            <DropdownMenuRadioItem
                                key={option.value}
                                value={option.value}
                            >
                                {Icon && <Icon aria-hidden />}
                                {option.label}
                            </DropdownMenuRadioItem>
                        );
                    })}
                </DropdownMenuRadioGroup>
                {note && (
                    <>
                        <DropdownMenuSeparator />
                        <p className="px-1.5 py-1 text-xs text-muted-foreground">
                            {note}
                        </p>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * The Timeline's **Group by** menu in the toolbar: None, Room group and Room type. Picking one changes only the
 * headings, so it makes no request. The Room View keeps its toggle group (`GroupingToggle`).
 */
export function GroupByMenu({
    filters,
    onFiltersChange,
    groupingOptions,
}: {
    filters: Filters;
    onFiltersChange: (filters: Filters) => void;
    groupingOptions: Option[];
}) {
    return (
        <ViewMenu
            label="Group by"
            options={groupingOptions}
            icons={GROUPING_ICONS}
            value={filters.groupBy}
            onValueChange={(groupBy) =>
                onFiltersChange({
                    ...filters,
                    groupBy: groupBy as App.Enums.StayViewGrouping,
                })
            }
        />
    );
}

/**
 * The Timeline's **Cell value** menu in the toolbar: Bars, Occupancy and Availability.
 * See docs/18-front-desk/03-stay-view.md#cell-values.
 */
export function CellValueMenu({
    cellValue,
    onCellValueChange,
}: {
    cellValue: CellValue;
    onCellValueChange: (value: CellValue) => void;
}) {
    return (
        <ViewMenu
            label="Cell value"
            options={CELL_VALUE_OPTIONS}
            icons={CELL_VALUE_ICONS}
            value={cellValue}
            onValueChange={(value) => onCellValueChange(value as CellValue)}
            note="Occupancy and Availability fold each row to its count per night. Open a row to see its bars."
        />
    );
}
