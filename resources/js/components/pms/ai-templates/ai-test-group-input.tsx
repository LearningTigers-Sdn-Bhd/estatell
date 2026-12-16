import { useState } from 'react';
import {
    Combobox,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxList,
} from '@/components/ui/combobox';

type Option = { value: string; label: string };

/** Pick a group the template already uses, or type a new one. Leaving the field keeps what is typed. */
export function AiTestGroupInput({
    id,
    value,
    onChange,
    groups,
    invalid,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    groups: string[];
    invalid?: boolean;
}) {
    const [query, setQuery] = useState(value);
    const typed = query.trim();
    const names = [...new Set([...groups, ...(value === '' ? [] : [value])])];
    const items: Option[] = [
        ...names.map((name) => ({ value: name, label: name })),
        ...(typed !== '' &&
        !names.some((name) => name.toLowerCase() === typed.toLowerCase())
            ? [{ value: typed, label: `Add "${typed}"` }]
            : []),
    ];

    return (
        <Combobox
            items={items}
            autoHighlight
            value={value === '' ? null : { value, label: value }}
            inputValue={query}
            onInputValueChange={setQuery}
            onValueChange={(next) => {
                const picked = (next as Option | null)?.value ?? '';

                onChange(picked);
                setQuery(picked);
            }}
            isItemEqualToValue={(a, b) => a.value === b.value}
            itemToStringLabel={(item) => item.label}
            itemToStringValue={(item) => item.value}
        >
            <ComboboxInput
                id={id}
                maxLength={255}
                placeholder="Choose or type a group"
                aria-invalid={invalid}
                className="w-full"
                onBlur={() => {
                    // "facts" is the group "Facts", not a second one.
                    const group =
                        names.find(
                            (name) =>
                                name.toLowerCase() === typed.toLowerCase(),
                        ) ?? typed;

                    if (group !== value) {
                        onChange(group);
                    }

                    setQuery(group);
                }}
            />
            <ComboboxContent>
                <ComboboxEmpty>Type a name to add a group.</ComboboxEmpty>
                <ComboboxList>
                    {(item: Option) => (
                        <ComboboxItem key={item.value} value={item}>
                            {item.label}
                        </ComboboxItem>
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}
