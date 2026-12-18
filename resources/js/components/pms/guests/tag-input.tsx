import { useState } from 'react';
import {
    Combobox,
    ComboboxChip,
    ComboboxChips,
    ComboboxChipsInput,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxItem,
    ComboboxList,
    ComboboxValue,
    useComboboxAnchor,
} from '@/components/ui/combobox';

type TagOption = { value: string; label: string };

type Props = {
    id: string;
    name?: string;
    value: string[];
    onChange: (value: string[]) => void;
    /** Names of the property's existing tags. */
    suggestions: string[];
    invalid?: boolean;
    /** The longest name that can be typed. */
    maxLength?: number;
    placeholder?: string;
    /** Shown when nothing matches and nothing is typed. */
    emptyText?: string;
};

/**
 * A multi-select combobox for a guest's tags. Pick an existing tag, or type a new name and choose
 * "Create". A new name creates the tag when the guest is saved. The blog editor reuses it for a
 * post's keywords.
 */
export function TagInput({
    id,
    name,
    value,
    onChange,
    suggestions,
    invalid,
    maxLength = 50,
    placeholder = 'Search or create tags',
    emptyText = 'Type a name to create a tag.',
}: Props) {
    const anchor = useComboboxAnchor();
    const [query, setQuery] = useState('');

    const known = new Set(
        [...suggestions, ...value].map((tag) => tag.toLowerCase()),
    );
    const typed = query.trim().slice(0, maxLength);
    const items: TagOption[] = [
        ...[...new Set([...suggestions, ...value])].map((tag) => ({
            value: tag,
            label: tag,
        })),
        ...(typed !== '' && !known.has(typed.toLowerCase())
            ? [{ value: typed, label: `Create "${typed}"` }]
            : []),
    ];
    const selected = value.map((tag) => ({ value: tag, label: tag }));

    return (
        <Combobox
            items={items}
            multiple
            autoHighlight
            name={name}
            value={selected}
            inputValue={query}
            onInputValueChange={setQuery}
            onValueChange={(next) => {
                onChange((next as TagOption[]).map((item) => item.value));
                setQuery('');
            }}
            isItemEqualToValue={(a, b) => a.value === b.value}
            itemToStringLabel={(item) => item.label}
            itemToStringValue={(item) => item.value}
        >
            <ComboboxValue>
                {(selectedItems: TagOption[]) => (
                    <ComboboxChips ref={anchor} aria-invalid={invalid}>
                        {selectedItems.map((item) => (
                            <ComboboxChip
                                key={item.value}
                                aria-label={item.label}
                            >
                                {item.label}
                            </ComboboxChip>
                        ))}
                        <ComboboxChipsInput
                            id={id}
                            maxLength={maxLength}
                            placeholder={
                                selectedItems.length === 0 ? placeholder : ''
                            }
                        />
                    </ComboboxChips>
                )}
            </ComboboxValue>
            <ComboboxContent anchor={anchor}>
                <ComboboxEmpty>{emptyText}</ComboboxEmpty>
                <ComboboxList>
                    {(item: TagOption) => (
                        <ComboboxItem key={item.value} value={item}>
                            {item.label}
                        </ComboboxItem>
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}
