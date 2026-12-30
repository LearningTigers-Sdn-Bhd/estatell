import { Combobox as ComboboxPrimitive } from '@base-ui/react/combobox';
import { CheckIcon } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import {
    Combobox,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxList,
} from '@/components/ui/combobox';
import {
    GUEST_SEARCH_MIN_LENGTH,
    useGuestSearch,
} from '@/hooks/use-guest-search';

type Guest = App.Data.Guests.GuestOptionData;

/**
 * One guest in the list, highlighted in `bg-muted` so the badges keep their colours. It uses the Base UI item directly,
 * because the shadcn item turns every child to the highlight's text colour.
 */
function GuestItem({ guest }: { guest: Guest }) {
    return (
        <ComboboxPrimitive.Item
            value={guest}
            data-slot="combobox-item"
            className="relative flex w-full cursor-default items-center gap-2 rounded-md py-1 pr-8 pl-1.5 text-sm outline-hidden select-none data-highlighted:bg-muted data-disabled:pointer-events-none data-disabled:opacity-50"
        >
            <span className="flex min-w-0 flex-1 flex-col">
                <span className="flex items-center gap-2 truncate">
                    {guest.fullName}
                    {guest.isVip && <Badge>VIP</Badge>}
                    {guest.isBlacklisted && (
                        <Badge variant="destructive">Blacklisted</Badge>
                    )}
                </span>
                <span className="truncate text-xs text-muted-foreground">
                    {[guest.phone, guest.email].filter(Boolean).join(' · ') ||
                        'No contact details'}
                </span>
            </span>
            <ComboboxPrimitive.ItemIndicator className="pointer-events-none absolute right-2 flex size-4 items-center justify-center">
                <CheckIcon className="size-4" />
            </ComboboxPrimitive.ItemIndicator>
        </ComboboxPrimitive.Item>
    );
}

/**
 * Pick one existing guest. The server searches name, email and phone and sends the first few matches, so the list
 * is never filtered in the browser. The request waits for a pause in typing, and a slow answer to an older request
 * never replaces a newer one. `suggestions` show before anything is typed, and come first in the results.
 */
export function GuestPicker({
    id,
    value,
    onChange,
    invalid,
    suggestions = [],
}: {
    id?: string;
    value: Guest | null;
    onChange: (guest: Guest | null) => void;
    invalid?: boolean;
    suggestions?: Guest[];
}) {
    const [query, setQuery] = useState('');
    const { results, searching } = useGuestSearch(query);
    const text = query.trim();

    const isSuggested = (guest: Guest) =>
        suggestions.some((suggestion) => suggestion.id === guest.id);
    const found =
        text.length < GUEST_SEARCH_MIN_LENGTH
            ? suggestions
            : [
                  ...results.filter(isSuggested),
                  ...results.filter((guest) => !isSuggested(guest)),
              ];
    const items =
        value && !found.some((guest) => guest.id === value.id)
            ? [...found, value]
            : found;

    return (
        <Combobox
            items={items}
            value={value}
            onValueChange={(next) => onChange(next as Guest | null)}
            onInputValueChange={(next, details) => {
                if (details.reason !== 'item-press') {
                    setQuery(next);
                }
            }}
            itemToStringLabel={(guest: Guest) => guest.fullName}
            isItemEqualToValue={(item: Guest, selected: Guest) =>
                item.id === selected.id
            }
            filter={null}
        >
            <ComboboxInput
                id={id}
                className="w-full"
                placeholder="Search by name, phone or email"
                autoComplete="off"
                showClear
                aria-invalid={invalid}
            />
            <ComboboxContent>
                <ComboboxEmpty>
                    {searching
                        ? 'Searching…'
                        : text.length < GUEST_SEARCH_MIN_LENGTH
                          ? 'Type at least 2 letters to search.'
                          : 'No guests found.'}
                </ComboboxEmpty>
                <ComboboxList>
                    {(guest: Guest) => (
                        <GuestItem key={guest.id} guest={guest} />
                    )}
                </ComboboxList>
            </ComboboxContent>
        </Combobox>
    );
}
