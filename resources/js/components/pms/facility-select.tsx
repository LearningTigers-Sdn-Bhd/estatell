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

type Group = { value: string; items: EnumOption[] };

/** The options under their group heading (Activities, Facilities), in the order the groups first appear. */
export function facilityGroups(options: EnumOption[]): Group[] {
    const groups: Group[] = [];

    for (const option of options) {
        const name = option.group ?? '';
        const group = groups.find((one) => one.value === name);

        if (group) {
            group.items.push(option);
        } else {
            groups.push({ value: name, items: [option] });
        }
    }

    return groups;
}

/**
 * A searchable picker of an activity or facility: type to filter by name, under the Activities and Facilities headings,
 * with each option's capacity under its name. The first match is highlighted as you type, so Enter picks it; Enter never
 * submits the form. The options come from `facilityPickerOptions`. See docs/33-facilities/07-activities.md#book-sheet.
 */
export function FacilitySelect({
    id,
    name,
    options,
    value,
    onValueChange,
    placeholder = 'Search activities and facilities',
    disabled,
    invalid,
}: {
    id: string;
    name?: string;
    options: EnumOption[];
    /** The facility id as text, or empty when none is picked. */
    value: string;
    onValueChange: (value: string) => void;
    placeholder?: string;
    disabled?: boolean;
    invalid?: boolean;
}) {
    const selected = options.find((option) => option.value === value) ?? null;

    return (
        <Combobox
            items={facilityGroups(options)}
            name={name}
            value={selected}
            onValueChange={(next) =>
                onValueChange((next as EnumOption | null)?.value ?? '')
            }
            itemToStringLabel={(item: EnumOption) => item.label}
            itemToStringValue={(item: EnumOption) => item.value}
            isItemEqualToValue={(item: EnumOption, picked: EnumOption) =>
                item.value === picked.value
            }
            disabled={disabled}
            autoHighlight
        >
            <ComboboxInput
                id={id}
                className="w-full"
                placeholder={placeholder}
                autoComplete="off"
                aria-invalid={invalid}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                    }
                }}
            />
            <ComboboxContent>
                <ComboboxEmpty>No activity or facility matches.</ComboboxEmpty>
                <ComboboxList>
                    {(group: Group) => (
                        <ComboboxGroup key={group.value} items={group.items}>
                            {group.value !== '' && (
                                <ComboboxLabel>{group.value}</ComboboxLabel>
                            )}
                            <ComboboxCollection>
                                {(option: EnumOption) => (
                                    <ComboboxItem
                                        key={option.value}
                                        value={option}
                                    >
                                        <span className="flex min-w-0 flex-col">
                                            <span className="truncate">
                                                {option.label}
                                            </span>
                                            {option.description && (
                                                <span className="truncate text-xs text-muted-foreground">
                                                    {option.description}
                                                </span>
                                            )}
                                        </span>
                                    </ComboboxItem>
                                )}
                            </ComboboxCollection>
                        </ComboboxGroup>
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}
