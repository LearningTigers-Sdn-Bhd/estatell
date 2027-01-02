import { useMemo, useRef, useState } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import {
    Combobox,
    ComboboxCollection,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxGroup,
    ComboboxInput,
    ComboboxItem,
    ComboboxLabel,
    ComboboxList,
} from '@/components/ui/combobox';
import { cn } from '@/lib/utils';

type Props = {
    id?: string;
    name?: string;
    /** The value of the picked option, or an empty string when none is picked. */
    value: string;
    onValueChange: (value: string) => void;
    /** Called when the list opens or closes, for example to load the options on first open. */
    onOpenChange?: (open: boolean) => void;
    /**
     * The same options as `EnumSelect`. An option with an empty value is not listed: its label ("None", "No transfer")
     * is the placeholder, and the clear button picks it.
     */
    options: EnumOption[];
    /** False for a field that must keep a value: no clear button, and emptying the text keeps the pick. */
    clearable?: boolean;
    disabled?: boolean;
    invalid?: boolean;
    /** Shown while nothing is picked, so it can say what empty means. */
    placeholder?: string;
    /** Text when the search matches nothing. */
    emptyText?: string;
    /**
     * The options are still loading. The open list keeps the height of a few rows, so it picks the side of the field that
     * has room for them: it does not change side once open.
     */
    loading?: boolean;
    'aria-label'?: string;
    className?: string;
};

type OptionGroup = { value: string; items: EnumOption[] };

/** The options under their `group` headings, in the order they first appear, or null when none has a group. */
function groupsOf(options: EnumOption[]): OptionGroup[] | null {
    if (!options.some((option) => option.group)) {
        return null;
    }

    const groups: OptionGroup[] = [];

    for (const option of options) {
        const heading = option.group ?? '';
        const group = groups.find((existing) => existing.value === heading);

        if (group) {
            group.items.push(option);
        } else {
            groups.push({ value: heading, items: [option] });
        }
    }

    return groups;
}

function OptionItem({ option }: { option: EnumOption }) {
    return (
        <ComboboxItem value={option} disabled={option.disabled}>
            <span className="flex min-w-0 flex-col">
                <span className="truncate">{option.label}</span>
                {option.description && (
                    <span className="max-w-sm text-xs text-muted-foreground">
                        {option.description}
                    </span>
                )}
            </span>
        </ComboboxItem>
    );
}

/**
 * A searchable picker for one value from a long option list. Type to filter; the clear button unsets the value. The
 * first match is highlighted as you type, so Enter picks it. Enter never submits the surrounding form. A click selects
 * the picked label, so typing replaces it. Use `EnumSelect` for a short list and `MultiCombobox` for many values.
 */
export function SearchableSelect({
    id,
    name,
    value,
    onValueChange,
    onOpenChange,
    options,
    clearable = true,
    disabled,
    invalid,
    placeholder,
    emptyText = 'No matches.',
    loading = false,
    className,
    ...props
}: Props) {
    const listed = options.filter((option) => option.value !== '');
    const groups = groupsOf(listed);
    const label = listed.find((option) => option.value === value)?.label;
    // Base UI writes the picked label back into the input when the value object changes. Forms rebuild their options on
    // every render, so a new object for the same pick would wipe what the user is typing.
    // `restores` asks for that write: a new object for the same pick.
    const [restores, setRestores] = useState(0);
    const selected = useMemo<EnumOption | null>(
        () => (label === undefined ? null : { value, label }),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [value, label, restores],
    );

    const inputRef = useRef<HTMLInputElement>(null);

    return (
        <Combobox
            items={groups ?? listed}
            name={name}
            value={selected}
            onInputValueChange={(_, details) => {
                // Escape on a closed list would empty the field. Keep the pick and let Escape close the dialog around it.
                if (details.reason === 'escape-key') {
                    details.cancel();
                }
            }}
            onValueChange={(next, details) => {
                if (details.reason === 'escape-key') {
                    details.cancel();
                    details.allowPropagation();

                    return;
                }

                const picked = (next as EnumOption | null)?.value ?? '';

                // Picking the current value again is no change: it must not reset the fields that depend on it or save again.
                if (picked === value || (picked === '' && !clearable)) {
                    return;
                }

                onValueChange(picked);

                // As in `EnumSelect`: the hidden input changes without a DOM event, so tell a surrounding Inertia <Form>.
                const form = inputRef.current?.closest('form');
                requestAnimationFrame(() =>
                    form?.dispatchEvent(new Event('change', { bubbles: true })),
                );
            }}
            onOpenChange={(open) => onOpenChange?.(open)}
            isItemEqualToValue={(item, picked) => item.value === picked.value}
            itemToStringLabel={(item) => item.label}
            itemToStringValue={(item) => item.value}
            disabled={disabled}
            autoHighlight
        >
            <ComboboxInput
                ref={inputRef}
                id={id}
                placeholder={
                    placeholder ??
                    options.find((option) => option.value === '')?.label ??
                    'Search'
                }
                showClear={clearable}
                disabled={disabled}
                aria-label={props['aria-label']}
                aria-invalid={invalid}
                className={cn('w-full', className)}
                onClick={(event) => {
                    if (event.currentTarget.value === label) {
                        event.currentTarget.select();
                    }
                }}
                onBlur={(event) => {
                    // The text was emptied without opening the list and the field keeps its pick: show the pick again.
                    if (event.currentTarget.value !== (label ?? '')) {
                        setRestores((count) => count + 1);
                    }
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                    }
                }}
            />
            <ComboboxContent className="w-max max-w-(--available-width)">
                <ComboboxEmpty
                    className={cn(loading && 'min-h-40 items-center')}
                >
                    {loading ? 'Loading…' : emptyText}
                </ComboboxEmpty>
                <ComboboxList>
                    {groups
                        ? (group: OptionGroup) => (
                              <ComboboxGroup
                                  key={group.value}
                                  items={group.items}
                              >
                                  {group.value !== '' && (
                                      <ComboboxLabel>
                                          {group.value}
                                      </ComboboxLabel>
                                  )}
                                  <ComboboxCollection>
                                      {(option: EnumOption) => (
                                          <OptionItem
                                              key={option.value}
                                              option={option}
                                          />
                                      )}
                                  </ComboboxCollection>
                              </ComboboxGroup>
                          )
                        : (option: EnumOption) => (
                              <OptionItem key={option.value} option={option} />
                          )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}
