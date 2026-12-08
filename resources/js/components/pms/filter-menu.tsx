import { ChevronDown } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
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
function FilterMenuTrigger({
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
function grouped<TOption extends { group?: string }>(
    options: TOption[],
): [string, TOption[]][] {
    const groups = new Map<string, TOption[]>();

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

/**
 * Tick one or more values from a menu. The button reads "{label}: All" with nothing ticked, "{label}: Confirmed" with
 * one, and the label with a count badge with more. The menu stays open while ticking, and each tick calls `onChange`
 * with the ticked values in the order of the options. An option's `count` shows after its label, and options
 * with a `group` sit under its heading.
 */
export function FilterTickMenu({
    label,
    options,
    value,
    onChange,
}: {
    label: string;
    options: {
        value: string;
        label: string;
        count?: number;
        group?: string;
    }[];
    value: string[];
    onChange: (value: string[]) => void;
}) {
    return (
        <DropdownMenu>
            <FilterMenuTrigger
                label={label}
                value={
                    value.length > 1
                        ? undefined
                        : (options.find((option) => option.value === value[0])
                              ?.label ?? 'All')
                }
                count={value.length > 1 ? value.length : undefined}
            />
            <DropdownMenuContent
                align="start"
                className="max-h-72 w-max max-w-sm min-w-48"
            >
                {grouped(options).map(([name, items]) => (
                    <DropdownMenuGroup key={name}>
                        {name !== '' && (
                            <DropdownMenuLabel>{name}</DropdownMenuLabel>
                        )}
                        {items.map((option) => (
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
                                {option.count !== undefined && (
                                    <span className="ml-auto text-muted-foreground tabular-nums">
                                        {option.count}
                                    </span>
                                )}
                            </DropdownMenuCheckboxItem>
                        ))}
                    </DropdownMenuGroup>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
