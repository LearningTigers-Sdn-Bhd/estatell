import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { hiddenAfter } from '@/components/pms/facilities/activity-filter';
import { ActivityPickerSheet } from '@/components/pms/facilities/activity-picker-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupButton,
} from '@/components/ui/input-group';

type Activity = App.Data.Facilities.ActivityFilterOptionData;

/**
 * The Activity Calendar's activity filter: the shown activities as chips in an input group, with **Add** at the end to
 * open the picker Sheet. ✕ on a chip hides that activity at once; the last chip has none, so something always shows.
 * With nothing hidden the field reads "All activities". Unavailable activities are never chips: they cannot be hidden. See docs/33-facilities/07-activities.md#activity-filter.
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
    const [picking, setPicking] = useState(false);
    const available = activities.filter((activity) => activity.available);
    const allIds = available.map((activity) => activity.id);
    const shown = available.filter((activity) => !hidden.includes(activity.id));

    return (
        <div className="flex flex-col gap-1.5">
            <span id="activity-filter-label" className="text-sm font-medium">
                Activities
            </span>
            <InputGroup
                role="group"
                aria-labelledby="activity-filter-label"
                className="h-auto min-h-8"
            >
                <div className="flex flex-1 flex-wrap items-center gap-1 px-2 py-1">
                    {hidden.length === 0 ? (
                        <span className="text-sm text-muted-foreground">
                            All activities
                        </span>
                    ) : (
                        shown.map((activity) => (
                            <Badge key={activity.id} variant="secondary">
                                {activity.name}
                                {shown.length > 1 && (
                                    <button
                                        type="button"
                                        aria-label={`Hide ${activity.name}`}
                                        className="-mr-1 rounded-sm outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring/50"
                                        onClick={() => {
                                            const next = hiddenAfter(
                                                allIds,
                                                hidden,
                                                [activity.id],
                                                false,
                                            );

                                            if (next !== null) {
                                                onHiddenChange(next);
                                            }
                                        }}
                                    >
                                        <X className="size-3" />
                                    </button>
                                )}
                            </Badge>
                        ))
                    )}
                </div>
                <InputGroupAddon align="inline-end">
                    <InputGroupButton onClick={() => setPicking(true)}>
                        <Plus data-icon="inline-start" />
                        Add
                    </InputGroupButton>
                </InputGroupAddon>
            </InputGroup>
            {hidden.length > 0 && (
                <p className="flex items-center gap-1 text-sm text-muted-foreground">
                    {hidden.length}{' '}
                    {hidden.length === 1 ? 'activity' : 'activities'} hidden ·
                    <Button
                        type="button"
                        variant="link"
                        className="h-auto p-0"
                        onClick={() => onHiddenChange([])}
                    >
                        Show all
                    </Button>
                </p>
            )}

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
