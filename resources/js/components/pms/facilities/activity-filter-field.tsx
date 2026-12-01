import { Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import { hiddenAfter } from '@/components/pms/facilities/activity-filter';
import { ActivityPickerSheet } from '@/components/pms/facilities/activity-picker-sheet';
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

type Activity = App.Data.Facilities.ActivityFilterOptionData;

/**
 * The Activity Calendar's activity filter: a multiselect like Bookinglayer's. The field holds the shown activities as
 * chips; clicking it opens a dropdown of the shown activities, and typing filters that list. Unticking a row or ✕ on a
 * chip hides that activity at once. The dropdown keeps the rows it opened with, so an unticked row can be ticked again
 * before it closes. **+ Add**, a button on the field's row, opens the picker Sheet with every activity; **Show all** beside it clears the filter.
 * The last shown activity cannot be hidden, so something always shows. With nothing hidden the field reads
 * "All activities". Unavailable activities are never in the field: they cannot be hidden.
 * See docs/33-facilities/07-activities.md#activity-filter.
 */
export function ActivityFilterField({
    activities,
    hidden,
    onHiddenChange,
}: {
    activities: Activity[];
    hidden: number[];
    onHiddenChange: (hidden: number[]) => void;
}) {
    const anchor = useComboboxAnchor();
    const [picking, setPicking] = useState(false);
    const [openedWith, setOpenedWith] = useState<Activity[] | null>(null);
    const available = activities.filter((activity) => activity.available);
    const allIds = available.map((activity) => activity.id);
    const shown = available.filter((activity) => !hidden.includes(activity.id));
    const onlyOneShown = shown.length === 1;

    const changeShown = (next: Activity[]) => {
        const nextIds = next.map((activity) => activity.id);
        const removed = shown
            .filter((activity) => !nextIds.includes(activity.id))
            .map((activity) => activity.id);
        const added = nextIds.filter((id) => hidden.includes(id));
        const afterAdding = hiddenAfter(allIds, hidden, added, true) ?? hidden;
        const result = hiddenAfter(allIds, afterAdding, removed, false);

        if (result !== null) {
            onHiddenChange(result);
        }
    };

    return (
        <div className="flex flex-col gap-1.5">
            <label
                htmlFor="activity-filter"
                className="text-sm font-medium tabular-nums"
            >
                Activities ({shown.length})
            </label>
            <div className="flex items-start gap-2">
                <Combobox
                    items={openedWith ?? shown}
                    multiple
                    value={shown}
                    onValueChange={(next) => changeShown(next as Activity[])}
                    onOpenChange={(open) => setOpenedWith(open ? shown : null)}
                    itemToStringLabel={(activity: Activity) => activity.name}
                    itemToStringValue={(activity: Activity) =>
                        String(activity.id)
                    }
                    isItemEqualToValue={(item: Activity, selected: Activity) =>
                        item.id === selected.id
                    }
                >
                    <ComboboxValue>
                        {(selected: Activity[]) => (
                            <ComboboxChips ref={anchor} className="flex-1">
                                {hidden.length > 0 &&
                                    selected.map((activity) => (
                                        <ComboboxChip
                                            key={activity.id}
                                            aria-label={activity.name}
                                            showRemove={!onlyOneShown}
                                        >
                                            {activity.name}
                                        </ComboboxChip>
                                    ))}
                                <ComboboxChipsInput
                                    id="activity-filter"
                                    placeholder={
                                        hidden.length === 0
                                            ? 'All activities'
                                            : 'Search'
                                    }
                                />
                                <ComboboxTrigger
                                    aria-label="Open activities"
                                    className="ml-auto flex items-center px-1"
                                />
                            </ComboboxChips>
                        )}
                    </ComboboxValue>
                    <ComboboxContent anchor={anchor}>
                        <ComboboxEmpty>No activities match.</ComboboxEmpty>
                        <ComboboxList>
                            {(activity: Activity) => (
                                <ComboboxItem
                                    key={activity.id}
                                    value={activity}
                                    disabled={
                                        onlyOneShown &&
                                        !hidden.includes(activity.id)
                                    }
                                >
                                    {activity.name}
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

            <ActivityPickerSheet
                open={picking}
                onOpenChange={setPicking}
                activities={activities}
                hidden={hidden}
                onHiddenChange={onHiddenChange}
            />
        </div>
    );
}
