import { ChevronDown } from 'lucide-react';
import { useRef } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Combobox,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxList,
    ComboboxTrigger,
} from '@/components/ui/combobox';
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
 * The text of a filter button: "Source: Walk-in" with a `value`, or the label with a badge when more than one is
 * ticked (`count`).
 */
export function FilterButtonText({
    label,
    value,
    count,
}: {
    label: string;
    value?: ReactNode;
    count?: number;
}) {
    return (
        <>
            {value === undefined ? (
                label
            ) : (
                <>
                    <span className="text-muted-foreground">{label}:</span>
                    <span className="max-w-48 truncate">{value}</span>
                </>
            )}
            {count !== undefined && <Badge variant="secondary">{count}</Badge>}
        </>
    );
}

/** The button of a filter menu. */
function FilterMenuTrigger(props: ComponentProps<typeof FilterButtonText>) {
    return (
        <DropdownMenuTrigger
            render={
                <Button
                    type="button"
                    variant="outline"
                    className="max-w-full justify-start"
                />
            }
        >
            <FilterButtonText {...props} />
            <ChevronDown data-icon="inline-end" className="ml-auto" />
        </DropdownMenuTrigger>
    );
}

/**
 * What the button of a tick list says: All, the one ticked label, or a count. A ticked value that is not among the
 * options counts too, so the button never reads All while a filter is on. `countOnly` shows the count for one value too.
 */
function tickedText(
    options: { value: string; label: string }[],
    value: string[],
    countOnly: boolean,
): { value?: string; count?: number } {
    if (value.length === 0) {
        return { value: 'All' };
    }

    const only =
        value.length === 1 && !countOnly
            ? options.find((option) => option.value === value[0])
            : undefined;

    return only ? { value: only.label } : { count: value.length };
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
    countOnly = false,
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
    /** Shows the count for one ticked value too, where names can be long. */
    countOnly?: boolean;
}) {
    return (
        <DropdownMenu>
            <FilterMenuTrigger
                label={label}
                {...tickedText(options, value, countOnly)}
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

/**
 * `FilterTickMenu` with a search box on top, for a list too long to scan. The button shows the count for one ticked
 * value too, because names can be long. The menu and the search text stay while ticking.
 */
export function FilterSearchMenu({
    label,
    options,
    value,
    onChange,
}: {
    label: string;
    options: EnumOption[];
    value: string[];
    onChange: (value: string[]) => void;
}) {
    const noun = label.toLowerCase();

    return (
        <Combobox
            items={options}
            multiple
            value={options.filter((option) => value.includes(option.value))}
            onValueChange={(next: EnumOption[]) =>
                onChange(
                    options
                        .filter((option) =>
                            next.some((one) => one.value === option.value),
                        )
                        .map((option) => option.value),
                )
            }
            onInputValueChange={(_, details) => {
                if (details.isItemPress) {
                    details.cancel();
                }
            }}
            isItemEqualToValue={(item: EnumOption, picked: EnumOption) =>
                item.value === picked.value
            }
        >
            <ComboboxTrigger
                render={
                    <Button
                        type="button"
                        variant="outline"
                        className="max-w-full justify-start pr-2 [&>svg]:ml-auto [&>svg]:text-foreground"
                    />
                }
            >
                <FilterButtonText
                    label={label}
                    {...tickedText(options, value, true)}
                />
            </ComboboxTrigger>
            <ComboboxContent className="w-64">
                <ComboboxInput
                    showTrigger={false}
                    placeholder={`Search ${noun}`}
                    aria-label={`Search ${noun}`}
                />
                <ComboboxEmpty>No {noun} matches.</ComboboxEmpty>
                <ComboboxList>
                    {(option: EnumOption) => (
                        <ComboboxItem key={option.value} value={option}>
                            <span className="truncate">{option.label}</span>
                        </ComboboxItem>
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}
