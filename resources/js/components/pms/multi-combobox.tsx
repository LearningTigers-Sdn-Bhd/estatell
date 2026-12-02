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

export type MultiComboboxOption = {
    value: string;
    label: string;
    /** A second line in the dropdown, for example how the item is sold or why it is disabled. */
    description?: string;
    disabled?: boolean;
};

export function MultiCombobox({
    id,
    name,
    items,
    value,
    onValueChange,
    placeholder,
    emptyLabel = 'No matching charge codes.',
    invalid,
    disabled,
    maxChips,
    summarize = false,
}: {
    id: string;
    name: string;
    items: MultiComboboxOption[];
    value: string[];
    onValueChange: (value: string[]) => void;
    placeholder: string;
    emptyLabel?: string;
    invalid?: boolean;
    disabled?: boolean;
    /** Show only this many chips, then a "+N" badge for the rest, so a narrow cell stays on one line. */
    maxChips?: number;
    /** Show one badge in place of the chips, "Selected (2)", with the picked names in its tooltip. Wins over `maxChips`. */
    summarize?: boolean;
}) {
    const anchor = useComboboxAnchor();
    const selected = items.filter((item) => value.includes(item.value));

    return (
        <Combobox
            items={items}
            multiple
            name={name}
            disabled={disabled}
            value={selected}
            onValueChange={(next) =>
                onValueChange(
                    (next as MultiComboboxOption[]).map((item) => item.value),
                )
            }
            itemToStringLabel={(item) => item.label}
            itemToStringValue={(item) => item.value}
        >
            <ComboboxValue>
                {(selectedItems: MultiComboboxOption[]) => (
                    <ComboboxChips ref={anchor} aria-invalid={invalid}>
                        {summarize && selectedItems.length > 0 && (
                            <span
                                className="flex h-[calc(--spacing(5.25))] items-center rounded-sm bg-muted px-1.5 text-xs font-medium whitespace-nowrap text-foreground"
                                title={selectedItems
                                    .map((item) => item.label)
                                    .join(', ')}
                            >
                                {`Selected (${selectedItems.length})`}
                            </span>
                        )}
                        {!summarize &&
                            (maxChips === undefined
                                ? selectedItems
                                : selectedItems.slice(0, maxChips)
                            ).map((item) => (
                                <ComboboxChip
                                    key={item.value}
                                    aria-label={item.label}
                                >
                                    {item.label}
                                </ComboboxChip>
                            ))}
                        {!summarize &&
                            maxChips !== undefined &&
                            selectedItems.length > maxChips && (
                                <span
                                    className="flex h-[calc(--spacing(5.25))] items-center rounded-sm bg-muted px-1.5 text-xs font-medium text-muted-foreground"
                                    title={selectedItems
                                        .slice(maxChips)
                                        .map((item) => item.label)
                                        .join(', ')}
                                >
                                    +{selectedItems.length - maxChips}
                                </span>
                            )}
                        <ComboboxChipsInput
                            id={id}
                            placeholder={
                                selectedItems.length === 0 ? placeholder : ''
                            }
                        />
                    </ComboboxChips>
                )}
            </ComboboxValue>
            <ComboboxContent anchor={anchor}>
                <ComboboxEmpty>{emptyLabel}</ComboboxEmpty>
                <ComboboxList>
                    {(item: MultiComboboxOption) => (
                        <ComboboxItem
                            key={item.value}
                            value={item}
                            disabled={item.disabled}
                        >
                            {item.description ? (
                                <span className="flex flex-col">
                                    <span>{item.label}</span>
                                    <span className="text-xs text-muted-foreground">
                                        {item.description}
                                    </span>
                                </span>
                            ) : (
                                item.label
                            )}
                        </ComboboxItem>
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}
