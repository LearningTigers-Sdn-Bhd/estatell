import { PlusIcon, PowerIcon } from 'lucide-react';
import { Fragment, useState } from 'react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import {
    Combobox,
    ComboboxChip,
    ComboboxChips,
    ComboboxChipsInput,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxList,
    ComboboxSeparator,
    ComboboxValue,
    useComboboxAnchor,
} from '@/components/ui/combobox';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { InputGroupAddon } from '@/components/ui/input-group';
import { pickKey, pickStatus, pickerItems } from '@/lib/transport-picks';
import type {
    TransportPick,
    TransportPickOption,
    TransportPickerItem,
} from '@/lib/transport-picks';

type BaseProps = {
    id: string;
    name: string;
    options: TransportPickOption[];
    placeholder: string;
    /** Rows not to list, for example a boat already on another sailing at that time. */
    hidden?: (id: number) => boolean;
    invalid?: boolean;
    disabled?: boolean;
};

/**
 * Pick one vehicle or crew member, or type a name that is not on the list: the last row offers **+ Add "…"** (or
 * **Turn on "…"** for a turned-off one), and the form sends the name for the server to add when it saves. A picked new
 * name shows a New badge. See docs/24-transportation/05-vehicles-crew.md#add-by-name.
 */
export function TransportPicker({
    id,
    name,
    options,
    placeholder,
    hidden,
    invalid,
    disabled,
    value,
    onValueChange,
}: BaseProps & {
    value: TransportPick | null;
    onValueChange: (value: TransportPick | null) => void;
}) {
    const [query, setQuery] = useState('');
    const picked = value === null ? [] : [value];
    // While the input shows the picked name, list everything.
    const text = value !== null && query === value.name ? '' : query;
    const items = pickerItems(text, options, picked, hidden);
    // Kept even when the typed text filters it out of the menu, so typing never clears the pick.
    const selected = value === null ? null : itemOf(value, items);
    const status = value === null ? null : pickStatus(value, options);

    return (
        <Combobox
            items={items}
            name={name}
            disabled={disabled}
            value={selected}
            onValueChange={(next) =>
                onValueChange(
                    (next as TransportPickerItem | null)?.pick ?? null,
                )
            }
            onInputValueChange={(next, details) => {
                if (details.reason !== 'item-press') {
                    setQuery(next);
                }
            }}
            itemToStringLabel={(item: TransportPickerItem) => item.pick.name}
            itemToStringValue={(item: TransportPickerItem) => item.key}
            isItemEqualToValue={(
                item: TransportPickerItem,
                current: TransportPickerItem,
            ) => item.key === current.key}
            filter={null}
        >
            <ComboboxInput
                id={id}
                className="w-full"
                placeholder={placeholder}
                autoComplete="off"
                showClear={value !== null}
                aria-invalid={invalid}
                disabled={disabled}
            >
                {status !== null && status !== 'listed' && (
                    <InputGroupAddon align="inline-end">
                        <Badge variant="secondary">
                            {status === 'new' ? 'New' : 'Turn on'}
                        </Badge>
                    </InputGroupAddon>
                )}
            </ComboboxInput>
            <PickerMenu items={items} />
        </Combobox>
    );
}

/** Pick several crew members, typing names that are not on the list as with `TransportPicker`. */
export function MultiTransportPicker({
    id,
    name,
    options,
    placeholder,
    hidden,
    invalid,
    disabled,
    value,
    onValueChange,
}: BaseProps & {
    value: TransportPick[];
    onValueChange: (value: TransportPick[]) => void;
}) {
    const anchor = useComboboxAnchor();
    const [query, setQuery] = useState('');
    const items = pickerItems(query, options, value, hidden);
    const keys = new Set(value.map(pickKey));
    const selected = value.map((pick) => itemOf(pick, items));

    return (
        <Combobox
            items={items}
            multiple
            name={name}
            disabled={disabled}
            value={selected}
            onValueChange={(next) => {
                setQuery('');
                onValueChange(
                    (next as TransportPickerItem[]).map((item) => item.pick),
                );
            }}
            onInputValueChange={(next) => setQuery(next)}
            itemToStringLabel={(item: TransportPickerItem) => item.pick.name}
            itemToStringValue={(item: TransportPickerItem) => item.key}
            isItemEqualToValue={(
                item: TransportPickerItem,
                current: TransportPickerItem,
            ) => item.key === current.key}
            filter={null}
        >
            <ComboboxValue>
                {(selectedItems: TransportPickerItem[]) => (
                    <ComboboxChips ref={anchor} aria-invalid={invalid}>
                        {selectedItems.map((item) => (
                            <ComboboxChip
                                key={item.key}
                                aria-label={item.pick.name}
                            >
                                {item.pick.name}
                                {pickStatus(item.pick, options) !==
                                    'listed' && (
                                    <span className="text-muted-foreground">
                                        {pickStatus(item.pick, options) ===
                                        'new'
                                            ? 'New'
                                            : 'Turn on'}
                                    </span>
                                )}
                            </ComboboxChip>
                        ))}
                        <ComboboxChipsInput
                            id={id}
                            placeholder={keys.size === 0 ? placeholder : ''}
                        />
                    </ComboboxChips>
                )}
            </ComboboxValue>
            <PickerMenu items={items} anchor={anchor} />
        </Combobox>
    );
}

/** The menu row of a pick, or a plain row when the typed text hides it. */
function itemOf(
    pick: TransportPick,
    items: TransportPickerItem[],
): TransportPickerItem {
    return (
        items.find((item) => item.key === pickKey(pick)) ?? {
            key: pickKey(pick),
            kind: 'option',
            pick,
            label: pick.name,
        }
    );
}

function PickerMenu({
    items,
    anchor,
}: {
    items: TransportPickerItem[];
    anchor?: ReturnType<typeof useComboboxAnchor>;
}) {
    const listed = items.filter((item) => item.kind === 'option').length;

    return (
        <ComboboxContent anchor={anchor}>
            <ComboboxEmpty>Type a name to add one.</ComboboxEmpty>
            <ComboboxList>
                {(item: TransportPickerItem) => (
                    <Fragment key={item.key}>
                        {item.kind !== 'option' && listed > 0 && (
                            <ComboboxSeparator />
                        )}
                        <ComboboxItem value={item}>
                            {item.kind === 'add' && <PlusIcon />}
                            {item.kind === 'turn-on' && <PowerIcon />}
                            {item.description ? (
                                <span className="flex min-w-0 flex-col">
                                    <span className="truncate">
                                        {item.label}
                                    </span>
                                    <span className="truncate text-xs text-muted-foreground">
                                        {item.description}
                                    </span>
                                </span>
                            ) : (
                                <span className="truncate">{item.label}</span>
                            )}
                        </ComboboxItem>
                    </Fragment>
                )}
            </ComboboxList>
        </ComboboxContent>
    );
}

/**
 * A picker Field with, while the pick is a new name, columns for its details beside it: Plate (or Reg. no.) and Seats
 * for a vehicle (`columns` 2), Phone for a person (`columns` 1). Without `detail` the picker keeps the full width.
 * See docs/24-transportation/05-vehicles-crew.md#add-by-name.
 */
export function PickRow({
    children,
    detail,
    columns = 1,
}: {
    children: ReactNode;
    detail?: ReactNode;
    columns?: 1 | 2;
}) {
    if (!detail) {
        return children;
    }

    return (
        <div
            className={
                columns === 2
                    ? 'grid items-start gap-3 sm:grid-cols-[minmax(0,5fr)_minmax(0,3fr)_minmax(0,2fr)]'
                    : 'grid items-start gap-3 sm:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]'
            }
        >
            {children}
            {detail}
        </div>
    );
}

/** Plate (Reg. no. for a boat) and Seats of a new vehicle, for `PickRow` with `columns` 2. Both optional. */
export function NewVehicleFields({
    idPrefix,
    boat = false,
    registration,
    seats,
    onRegistrationChange,
    onSeatsChange,
    registrationError,
    seatsError,
}: {
    idPrefix: string;
    boat?: boolean;
    registration: string;
    seats: string;
    onRegistrationChange: (value: string) => void;
    onSeatsChange: (value: string) => void;
    registrationError?: string;
    seatsError?: string;
}) {
    return (
        <>
            <Field data-invalid={!!registrationError}>
                <FieldLabel htmlFor={`${idPrefix}-registration`}>
                    {boat ? 'Reg. no.' : 'Plate'}
                </FieldLabel>
                <Input
                    id={`${idPrefix}-registration`}
                    maxLength={30}
                    placeholder={boat ? 'e.g. SA10716' : 'e.g. SAB 1234 A'}
                    value={registration}
                    onChange={(event) =>
                        onRegistrationChange(event.target.value)
                    }
                    aria-invalid={!!registrationError}
                />
                <FieldError>{registrationError}</FieldError>
            </Field>
            <Field data-invalid={!!seatsError}>
                <FieldLabel htmlFor={`${idPrefix}-seats`}>Seats</FieldLabel>
                <Input
                    id={`${idPrefix}-seats`}
                    type="number"
                    inputMode="numeric"
                    min={1}
                    placeholder="No limit"
                    value={seats}
                    onChange={(event) => onSeatsChange(event.target.value)}
                    aria-invalid={!!seatsError}
                />
                <FieldError>{seatsError}</FieldError>
            </Field>
        </>
    );
}
