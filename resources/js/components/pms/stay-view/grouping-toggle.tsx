import { BedDouble, Layers, List } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';

type Filters = App.Data.StayView.StayViewFiltersData;
type Option = { value: string; label: string };

/** The icon of each Group by choice, shared with the Timeline's Group by menu. */
export const GROUPING_ICONS: Record<App.Enums.StayViewGrouping, LucideIcon> = {
    none: List,
    room_group: Layers,
    room_type: BedDouble,
};

/**
 * The Group by toggle group: None, Room group and Room type, each with its icon. The Room View has it in the toolbar; the
 * Timeline uses `GroupByMenu` instead. Picking one changes only the headings, so it makes no request.
 */
export function GroupingToggle({
    filters,
    onFiltersChange,
    groupingOptions,
    className,
}: {
    filters: Filters;
    onFiltersChange: (filters: Filters) => void;
    groupingOptions: Option[];
    className?: string;
}) {
    return (
        <ToggleGroup
            variant="outline"
            spacing={0}
            className={className}
            value={[filters.groupBy]}
            onValueChange={(value) =>
                value[0] &&
                onFiltersChange({
                    ...filters,
                    groupBy: value[0] as App.Enums.StayViewGrouping,
                })
            }
            aria-label="Group by"
        >
            {groupingOptions.map((option) => {
                const Icon =
                    GROUPING_ICONS[option.value as App.Enums.StayViewGrouping];

                return (
                    <ToggleGroupItem key={option.value} value={option.value}>
                        <Icon aria-hidden />
                        {option.label}
                    </ToggleGroupItem>
                );
            })}
        </ToggleGroup>
    );
}
