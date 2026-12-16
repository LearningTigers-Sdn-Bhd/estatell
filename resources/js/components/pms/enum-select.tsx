import { Select as SelectPrimitive } from '@base-ui/react/select';
import { CheckIcon } from 'lucide-react';
import { useRef } from 'react';
import type { ReactNode } from 'react';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

export type EnumOption = {
    value: string;
    label: string;
    /** Shown but not pickable, for example a room already picked on another line. */
    disabled?: boolean;
    /** Not listed in the menu, but still shown in the trigger while it is the value, for example a value kept until changed. */
    hidden?: boolean;
    /** A heading to list the option under. Options that share a group sit together, in the order they first appear. */
    group?: string;
    /** A second, muted line under the label in the menu, for example a price or why the option is disabled. */
    description?: ReactNode;
    /** An icon shown before the label in the menu and in the trigger when this option is picked. */
    icon?: ReactNode;
};

type Props = {
    options: EnumOption[];
    /** Controlled value. Leave out and pass `defaultValue` inside a plain `<Form>`. */
    value?: string;
    defaultValue?: string;
    onValueChange?: (value: string) => void;
    /** Called when the menu opens or closes, for example to load the options on first open. */
    onOpenChange?: (open: boolean) => void;
    /** Label for the empty value, for example "All statuses". Adds a first option with value "". */
    allLabel?: string;
    /** Shown while nothing is picked. */
    placeholder?: string;
    /** An icon shown at the start of the trigger. The menu then opens below the trigger instead of over it. */
    icon?: ReactNode;
    name?: string;
    id?: string;
    disabled?: boolean;
    'aria-label'?: string;
    'aria-invalid'?: boolean;
    className?: string;
    /** Extra classes for the menu, for example a fixed width. */
    menuClassName?: string;
    /**
     * `rich` makes the trigger as tall as a menu row: the picked option's icon, label and description. The menu opens
     * below it. Use it where the description helps pick, such as the AI template tool picker.
     */
    variant?: 'default' | 'rich';
    /** With `rich`: the icon and the second line shown while nothing is picked. */
    placeholderIcon?: ReactNode;
    placeholderDescription?: ReactNode;
};

/** Splits the options into groups by their `group`, keeping the order. Options without a group form one group. */
function groupOptions(
    items: EnumOption[],
): { name?: string; options: EnumOption[] }[] {
    const groups: { name?: string; options: EnumOption[] }[] = [];

    for (const option of items) {
        const group = groups.find((existing) => existing.name === option.group);

        if (group) {
            group.options.push(option);
        } else {
            groups.push({ name: option.group, options: [option] });
        }
    }

    return groups;
}

/**
 * A menu row of the rich variant: icon, label and description, highlighted in light grey. It uses Base UI's item
 * directly, because the shadcn item turns every child to the highlight's text colour, which would hide the muted
 * description and the icon's own colour.
 */
function RichSelectItem({ option }: { option: EnumOption }) {
    return (
        <SelectPrimitive.Item
            value={option.value}
            disabled={option.disabled}
            data-slot="select-item"
            className="relative flex w-full cursor-default items-start gap-2.5 rounded-md py-1.5 pr-8 pl-1.5 text-sm outline-hidden select-none data-highlighted:bg-muted data-disabled:pointer-events-none data-disabled:opacity-50"
        >
            <span className="shrink-0">{option.icon}</span>
            <span className="flex min-w-0 flex-col">
                <SelectPrimitive.ItemText className="truncate">
                    {option.label}
                </SelectPrimitive.ItemText>
                {option.description && (
                    <span className="text-xs text-muted-foreground">
                        {option.description}
                    </span>
                )}
            </span>
            <SelectPrimitive.ItemIndicator className="pointer-events-none absolute top-2 right-2 flex size-4 items-center justify-center">
                <CheckIcon className="size-4" />
            </SelectPrimitive.ItemIndicator>
        </SelectPrimitive.Item>
    );
}

/**
 * A Select filled from a PHP enum's `options()`.
 */
export function EnumSelect({
    options,
    value,
    defaultValue,
    onValueChange,
    onOpenChange,
    allLabel,
    placeholder,
    icon,
    name,
    id,
    disabled,
    className,
    menuClassName,
    variant = 'default',
    placeholderIcon,
    placeholderDescription,
    ...props
}: Props) {
    const rich = variant === 'rich';
    const items = allLabel
        ? [{ value: '', label: allLabel }, ...options]
        : options;
    const groups = groupOptions(items.filter((option) => !option.hidden));
    const triggerRef = useRef<HTMLButtonElement>(null);

    return (
        <Select
            name={name}
            items={items}
            value={value}
            defaultValue={defaultValue}
            disabled={disabled}
            onOpenChange={onOpenChange}
            onValueChange={(next) => {
                onValueChange?.((next as string | null) ?? '');

                // The Select sets its hidden input without a DOM event, so a surrounding Inertia <Form> would never see the change
                // (Save stays disabled on a form that guards unsaved changes). Tell the form once the input has the new value.
                const form = triggerRef.current?.closest('form');
                requestAnimationFrame(() =>
                    form?.dispatchEvent(new Event('change', { bubbles: true })),
                );
            }}
        >
            <SelectTrigger
                ref={triggerRef}
                id={id}
                className={cn(
                    rich &&
                        'h-auto w-full items-start gap-2.5 py-2 whitespace-normal data-[size=default]:h-auto *:data-[slot=select-value]:line-clamp-none [&>svg:last-child]:mt-2',
                    className,
                )}
                aria-label={props['aria-label']}
                aria-invalid={props['aria-invalid']}
            >
                {icon}
                <SelectValue placeholder={placeholder} className="min-w-0">
                    {(picked: string | null) => {
                        const option = items.find(
                            (candidate) => candidate.value === picked,
                        );

                        if (rich) {
                            return (
                                <span className="flex min-w-0 flex-1 items-start gap-2.5 text-left">
                                    <span className="shrink-0">
                                        {option?.icon ?? placeholderIcon}
                                    </span>
                                    <span className="flex min-w-0 flex-col">
                                        <span
                                            className={cn(
                                                'truncate font-medium',
                                                !option &&
                                                    'text-muted-foreground',
                                            )}
                                        >
                                            {option?.label ?? placeholder}
                                        </span>
                                        <span className="line-clamp-2 text-xs text-muted-foreground">
                                            {option
                                                ? option.description
                                                : placeholderDescription}
                                        </span>
                                    </span>
                                </span>
                            );
                        }

                        return (
                            <>
                                {option?.icon}
                                <span className="min-w-0 truncate">
                                    {option?.label ?? placeholder}
                                </span>
                            </>
                        );
                    }}
                </SelectValue>
            </SelectTrigger>
            <SelectContent
                alignItemWithTrigger={!icon && !rich}
                className={cn(
                    rich
                        ? 'max-h-[28rem] w-(--anchor-width)'
                        : 'max-h-72 w-max max-w-sm min-w-(--anchor-width)',
                    menuClassName,
                )}
            >
                {groups.map((group) => (
                    <SelectGroup key={group.name ?? ''}>
                        {group.name && <SelectLabel>{group.name}</SelectLabel>}
                        {group.options.map((option) =>
                            rich ? (
                                <RichSelectItem
                                    key={option.value}
                                    option={option}
                                />
                            ) : (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                    disabled={option.disabled}
                                    className="*:first:min-w-0 *:first:shrink *:first:whitespace-normal"
                                >
                                    {option.icon ? (
                                        <span className="flex min-w-0 items-start gap-2.5 py-0.5">
                                            <span className="mt-0.5 shrink-0">
                                                {option.icon}
                                            </span>
                                            <span className="flex min-w-0 flex-col">
                                                <span className="truncate">
                                                    {option.label}
                                                </span>
                                                {option.description && (
                                                    <span className="text-xs whitespace-normal text-muted-foreground">
                                                        {option.description}
                                                    </span>
                                                )}
                                            </span>
                                        </span>
                                    ) : option.description ? (
                                        <span className="flex min-w-0 flex-col">
                                            <span className="truncate">
                                                {option.label}
                                            </span>
                                            <span className="text-xs whitespace-normal text-muted-foreground">
                                                {option.description}
                                            </span>
                                        </span>
                                    ) : (
                                        <span className="truncate">
                                            {option.label}
                                        </span>
                                    )}
                                </SelectItem>
                            ),
                        )}
                    </SelectGroup>
                ))}
            </SelectContent>
        </Select>
    );
}
