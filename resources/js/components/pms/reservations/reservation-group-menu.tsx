import { ChevronDown } from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { GroupingOption, ReservationGrouping } from './reservation-query';

/**
 * The list's **Group** menu, beside Sort: the field that heads the cards and rows, or None. The server groups, because
 * the list has pages. See docs/12-reservations/18-list-views.md#phase-4-group-by.
 */
export function ReservationGroupMenu({
    groupBy,
    groupings,
    onGroupByChange,
}: {
    groupBy: ReservationGrouping;
    groupings: GroupingOption[];
    onGroupByChange: (groupBy: ReservationGrouping) => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={buttonVariants({ variant: 'outline' })}
            >
                <span className="sm:text-muted-foreground">
                    Group<span className="max-sm:sr-only">:</span>
                </span>
                <span className="max-sm:sr-only">
                    {
                        groupings.find((option) => option.value === groupBy)
                            ?.label
                    }
                </span>
                <ChevronDown data-icon="inline-end" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-48">
                <DropdownMenuGroup>
                    <DropdownMenuLabel>Group by</DropdownMenuLabel>
                    <DropdownMenuRadioGroup
                        value={groupBy}
                        onValueChange={(next) =>
                            onGroupByChange(next as ReservationGrouping)
                        }
                    >
                        {groupings.map((option) => (
                            <DropdownMenuRadioItem
                                key={option.value}
                                value={option.value}
                            >
                                {option.label}
                            </DropdownMenuRadioItem>
                        ))}
                    </DropdownMenuRadioGroup>
                </DropdownMenuGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
