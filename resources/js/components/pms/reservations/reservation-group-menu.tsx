import { ChevronDown } from 'lucide-react';
import { Fragment } from 'react';
import { buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { GroupingOption, ReservationGrouping } from './reservation-query';

/**
 * The list's **Group** menu, beside Sort: the field that heads the cards and rows, or None. The room fields sit
 * apart, because they list one row per room. The server groups, because the list has pages. See docs/12-reservations/18-list-views.md#phase-4-group-by.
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
    const sections = [
        {
            label: 'Group by',
            options: groupings.filter((option) => !option.listsRooms),
        },
        {
            label: 'One row per room',
            options: groupings.filter((option) => option.listsRooms),
        },
    ];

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
                <ChevronDown data-icon="inline-end" className="max-sm:hidden" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
                {sections.map((section, at) => (
                    <Fragment key={section.label}>
                        {at > 0 && <DropdownMenuSeparator />}
                        <DropdownMenuGroup>
                            <DropdownMenuLabel>
                                {section.label}
                            </DropdownMenuLabel>
                            <DropdownMenuRadioGroup
                                value={groupBy}
                                onValueChange={(next) =>
                                    onGroupByChange(next as ReservationGrouping)
                                }
                            >
                                {section.options.map((option) => (
                                    <DropdownMenuRadioItem
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </DropdownMenuRadioItem>
                                ))}
                            </DropdownMenuRadioGroup>
                        </DropdownMenuGroup>
                    </Fragment>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
