import { ChevronDown } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

/**
 * The button of a filter menu: "Source: Walk-in" with a `value`, or the label with a badge when more than one is
 * ticked (`count`).
 */
export function FilterMenuTrigger({
    label,
    value,
    count,
    icon,
}: {
    label: string;
    value?: ReactNode;
    count?: number;
    icon?: ReactNode;
}) {
    return (
        <DropdownMenuTrigger
            render={
                <Button
                    type="button"
                    variant="outline"
                    className="max-w-full"
                />
            }
        >
            {icon}
            {value === undefined ? (
                label
            ) : (
                <>
                    <span className="text-muted-foreground">{label}:</span>
                    <span className="max-w-48 truncate">{value}</span>
                </>
            )}
            {count !== undefined && <Badge variant="secondary">{count}</Badge>}
            <ChevronDown data-icon="inline-end" />
        </DropdownMenuTrigger>
    );
}

/** Splits the options by their `group`, in the order the groups first appear. */
function grouped(options: EnumOption[]): [string, EnumOption[]][] {
    const groups = new Map<string, EnumOption[]>();

    for (const option of options) {
        const name = option.group ?? '';
        groups.set(name, [...(groups.get(name) ?? []), option]);
    }

    return [...groups];
}

/**
 * Pick one value from a menu whose button reads "{label}: {picked}". `onValueChange` runs once the menu has closed and
 * given the focus back, so it can open a popover (the calendar of Custom dates).
 */
export function FilterMenu({
    label,
    options,
    value,
    onValueChange,
}: {
    label: string;
    options: EnumOption[];
    value: string;
    onValueChange: (value: string) => void;
}) {
    const picked = useRef<string | null>(null);

    return (
        <DropdownMenu
            onOpenChangeComplete={(open) => {
                const next = picked.current;
                picked.current = null;

                if (!open && next !== null) {
                    onValueChange(next);
                }
            }}
        >
            <FilterMenuTrigger
                label={label}
                value={options.find((option) => option.value === value)?.label}
            />
            <DropdownMenuContent
                align="start"
                className="max-h-72 w-max max-w-sm min-w-(--anchor-width)"
            >
                <DropdownMenuRadioGroup
                    value={value}
                    onValueChange={(next) => {
                        picked.current = next as string;
                    }}
                >
                    {grouped(options).map(([name, items]) => (
                        <DropdownMenuGroup key={name}>
                            {name !== '' && (
                                <DropdownMenuLabel>{name}</DropdownMenuLabel>
                            )}
                            {items.map((option) => (
                                <DropdownMenuRadioItem
                                    key={option.value}
                                    value={option.value}
                                    closeOnClick
                                >
                                    {option.label}
                                </DropdownMenuRadioItem>
                            ))}
                        </DropdownMenuGroup>
                    ))}
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
