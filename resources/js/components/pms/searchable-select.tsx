import type { EnumOption } from '@/components/pms/enum-select';
import {
    Combobox,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxList,
} from '@/components/ui/combobox';
import { cn } from '@/lib/utils';

type Props = {
    id: string;
    name?: string;
    /** The value of the picked option, or an empty string when none is picked. */
    value: string;
    onValueChange: (value: string) => void;
    options: EnumOption[];
    invalid?: boolean;
    /** Shown while nothing is picked, so it can say what empty means. */
    placeholder?: string;
    /** Text when the search matches nothing. */
    emptyText?: string;
    className?: string;
};

/**
 * A searchable picker for one value from a long option list. Type to filter; the clear button unsets the value. The
 * first match is highlighted as you type, so Enter picks it. Enter never submits the surrounding form. Use
 * `EnumSelect` for a short list and `MultiCombobox` for many values.
 */
export function SearchableSelect({
    id,
    name,
    value,
    onValueChange,
    options,
    invalid,
    placeholder = 'Search',
    emptyText = 'No matches.',
    className,
}: Props) {
    const selected = options.find((option) => option.value === value) ?? null;

    return (
        <Combobox
            items={options}
            name={name}
            value={selected}
            onValueChange={(next) =>
                onValueChange((next as EnumOption | null)?.value ?? '')
            }
            itemToStringLabel={(item) => item.label}
            itemToStringValue={(item) => item.value}
            autoHighlight
        >
            <ComboboxInput
                id={id}
                placeholder={placeholder}
                showClear
                aria-invalid={invalid}
                className={cn('w-full', className)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                    }
                }}
            />
            <ComboboxContent>
                <ComboboxEmpty>{emptyText}</ComboboxEmpty>
                <ComboboxList>
                    {(item: EnumOption) => (
                        <ComboboxItem key={item.value} value={item}>
                            <span className="truncate">{item.label}</span>
                        </ComboboxItem>
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}
