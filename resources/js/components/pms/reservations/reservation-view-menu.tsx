import {
    ArrowDownWideNarrow,
    ArrowUpNarrowWide,
    ChevronDown,
    Columns3,
    SlidersHorizontal,
} from 'lucide-react';
import { buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { isDescending, sortField, sortValue } from './reservation-query';

/** A Sort by field and the words of its two directions, from the server. */
export type SortOption = {
    value: string;
    label: string;
    ascending: string;
    descending: string;
};

/**
 * The list's **View** menu: Sort by, one of 6 fields, then its direction, and **Fields…** when `onEditFields` is given
 * (`settings.manage`). The trigger shows the current sort. Group by joins this menu later. List view also sorts by column header, with the same `sort` value, so both always
 * show the same sort. See docs/12-reservations/18-list-views.md#screen.
 */
export function ReservationViewMenu({
    sort,
    sorts,
    onSortChange,
    onEditFields,
}: {
    sort: string;
    sorts: SortOption[];
    onSortChange: (sort: string) => void;
    onEditFields?: () => void;
}) {
    const field = sortField(sort);
    const descending = isDescending(sort);
    const current = sorts.find((option) => option.value === field) ?? sorts[0];
    const DirectionIcon = descending ? ArrowDownWideNarrow : ArrowUpNarrowWide;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                className={buttonVariants({ variant: 'outline' })}
            >
                <SlidersHorizontal aria-hidden />
                View
                {current && (
                    <span className="text-muted-foreground max-sm:sr-only">
                        · {current.label}
                    </span>
                )}
                <DirectionIcon
                    aria-label={
                        current &&
                        (descending ? current.descending : current.ascending)
                    }
                    className="text-muted-foreground max-sm:hidden"
                />
                <ChevronDown data-icon="inline-end" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
                <DropdownMenuGroup>
                    <DropdownMenuLabel>Sort by</DropdownMenuLabel>
                    <DropdownMenuRadioGroup
                        value={current?.value}
                        onValueChange={(next) =>
                            onSortChange(sortValue(next as string, descending))
                        }
                    >
                        {sorts.map((option) => (
                            <DropdownMenuRadioItem
                                key={option.value}
                                value={option.value}
                            >
                                {option.label}
                            </DropdownMenuRadioItem>
                        ))}
                    </DropdownMenuRadioGroup>
                </DropdownMenuGroup>
                {current && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuGroup>
                            <DropdownMenuLabel>Direction</DropdownMenuLabel>
                            <DropdownMenuRadioGroup
                                value={descending ? 'descending' : 'ascending'}
                                onValueChange={(next) =>
                                    onSortChange(
                                        sortValue(
                                            current.value,
                                            next === 'descending',
                                        ),
                                    )
                                }
                            >
                                <DropdownMenuRadioItem value="ascending">
                                    <ArrowUpNarrowWide aria-hidden />
                                    {current.ascending}
                                </DropdownMenuRadioItem>
                                <DropdownMenuRadioItem value="descending">
                                    <ArrowDownWideNarrow aria-hidden />
                                    {current.descending}
                                </DropdownMenuRadioItem>
                            </DropdownMenuRadioGroup>
                        </DropdownMenuGroup>
                    </>
                )}
                {onEditFields && (
                    <>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onClick={onEditFields}>
                            <Columns3 aria-hidden />
                            Fields…
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
