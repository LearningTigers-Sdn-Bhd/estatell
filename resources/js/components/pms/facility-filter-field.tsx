import { Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import { hiddenAfter } from '@/components/pms/facility-filter';
import { FacilityPickerSheet } from '@/components/pms/facility-picker-sheet';
import type { FacilityFilterCopy } from '@/components/pms/facility-picker-sheet';
import { Button } from '@/components/ui/button';
import {
    Combobox,
    ComboboxChip,
    ComboboxChips,
    ComboboxChipsInput,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxItem,
    ComboboxList,
    ComboboxTrigger,
    ComboboxValue,
    useComboboxAnchor,
} from '@/components/ui/combobox';

type Item = App.Data.Facilities.FacilityFilterOptionData;

export type { FacilityFilterCopy };

/**
 * The activity and facility filter, a multiselect like Bookinglayer's, on the Activity Calendar and the Facility bookings
 * report. The field holds the shown items as chips; clicking it opens a dropdown of the shown items, and typing filters
 * that list. Unticking a row or ✕ on a chip hides that item at once. The dropdown keeps the rows it opened with, so an
 * unticked row can be ticked again before it closes. **+ Add**, a button on the field's row, opens the picker Sheet with
 * every item; **Show all** beside it clears the filter. The last shown item cannot be hidden, so something always
 * shows. With nothing hidden the field reads `copy.allLabel`. An unavailable item is left out of the field unless
 * `pickUnavailable` is set (the report, where its old bookings still show). The caller keeps `hidden`: the calendar in
 * the browser, the report in the URL. See docs/33-facilities/07-activities.md#activity-filter.
 */
export function FacilityFilterField({
    id,
    items,
    hidden,
    onHiddenChange,
    copy,
    showKind = false,
    pickUnavailable = false,
}: {
    id: string;
    items: Item[];
    hidden: number[];
    onHiddenChange: (hidden: number[]) => void;
    copy: FacilityFilterCopy;
    /** Shows a Kind column in the picker Sheet, for a list with both kinds. */
    showKind?: boolean;
    /** Lets an unavailable item be picked. */
    pickUnavailable?: boolean;
}) {
    const anchor = useComboboxAnchor();
    const [picking, setPicking] = useState(false);
    const [openedWith, setOpenedWith] = useState<Item[] | null>(null);
    const pickable = items.filter((item) => pickUnavailable || item.available);
    const allIds = pickable.map((item) => item.id);
    const shown = pickable.filter((item) => !hidden.includes(item.id));
    const onlyOneShown = shown.length === 1;
    const noun = copy.label.toLowerCase();

    const changeShown = (next: Item[]) => {
        const nextIds = next.map((item) => item.id);
        const removed = shown
            .filter((item) => !nextIds.includes(item.id))
            .map((item) => item.id);
        const added = nextIds.filter((itemId) => hidden.includes(itemId));
        const afterAdding = hiddenAfter(allIds, hidden, added, true) ?? hidden;
        const result = hiddenAfter(allIds, afterAdding, removed, false);

        if (result !== null) {
            onHiddenChange(result);
        }
    };

    return (
        <div className="flex flex-col gap-1.5">
            <label htmlFor={id} className="text-sm font-medium tabular-nums">
                {copy.label} ({shown.length})
            </label>
            <div className="flex items-start gap-2">
                <Combobox
                    items={openedWith ?? shown}
                    multiple
                    value={shown}
                    onValueChange={(next) => changeShown(next as Item[])}
                    onOpenChange={(open) => setOpenedWith(open ? shown : null)}
                    itemToStringLabel={(item: Item) => item.name}
                    itemToStringValue={(item: Item) => String(item.id)}
                    isItemEqualToValue={(item: Item, selected: Item) =>
                        item.id === selected.id
                    }
                >
                    <ComboboxValue>
                        {(selected: Item[]) => (
                            <ComboboxChips ref={anchor} className="flex-1">
                                {hidden.length > 0 &&
                                    selected.map((item) => (
                                        <ComboboxChip
                                            key={item.id}
                                            aria-label={item.name}
                                            showRemove={!onlyOneShown}
                                        >
                                            {item.name}
                                        </ComboboxChip>
                                    ))}
                                <ComboboxChipsInput
                                    id={id}
                                    placeholder={
                                        hidden.length === 0
                                            ? copy.allLabel
                                            : 'Search'
                                    }
                                />
                                <ComboboxTrigger
                                    aria-label={`Open ${noun}`}
                                    className="ml-auto flex items-center px-1"
                                />
                            </ComboboxChips>
                        )}
                    </ComboboxValue>
                    <ComboboxContent anchor={anchor}>
                        <ComboboxEmpty>No {noun} match.</ComboboxEmpty>
                        <ComboboxList>
                            {(item: Item) => (
                                <ComboboxItem
                                    key={item.id}
                                    value={item}
                                    disabled={
                                        onlyOneShown &&
                                        !hidden.includes(item.id)
                                    }
                                >
                                    {item.name}
                                </ComboboxItem>
                            )}
                        </ComboboxList>
                    </ComboboxContent>
                </Combobox>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setPicking(true)}
                >
                    <Plus data-icon="inline-start" />
                    Add
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    disabled={hidden.length === 0}
                    onClick={() => onHiddenChange([])}
                >
                    <Eye data-icon="inline-start" />
                    Show all
                </Button>
            </div>

            <FacilityPickerSheet
                open={picking}
                onOpenChange={setPicking}
                items={items}
                hidden={hidden}
                onHiddenChange={onHiddenChange}
                copy={copy}
                showKind={showKind}
                pickUnavailable={pickUnavailable}
            />
        </div>
    );
}
