import { CircleOff, Search } from 'lucide-react';
import { useState } from 'react';
import {
    hiddenAfter,
    matchesSearch,
} from '@/components/pms/facilities/activity-filter';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

type Activity = App.Data.Facilities.ActivityFilterOptionData;

/** How many session times show before the rest fold into +N, as on Settings › Activities. */
const SHOWN_SESSIONS = 3;

/** An activity's session start times as outline badges, at most three, then +N with the rest in a tooltip. */
function SessionTimes({ sessions }: { sessions: Activity['sessions'] }) {
    if (sessions.length === 0) {
        return <span className="text-muted-foreground">Any time</span>;
    }

    const ranges = sessions.map((session) => session.startsAt);
    const hidden = ranges.slice(SHOWN_SESSIONS);

    return (
        <div className="flex flex-wrap items-center gap-1">
            {ranges.slice(0, SHOWN_SESSIONS).map((range) => (
                <Badge key={range} variant="outline" className="tabular-nums">
                    {range}
                </Badge>
            ))}
            {hidden.length > 0 && (
                <Tooltip>
                    <TooltipTrigger
                        render={
                            <Badge
                                variant="secondary"
                                className="tabular-nums"
                                render={<button type="button" />}
                            />
                        }
                        aria-label={`${hidden.length} more sessions: ${hidden.join(', ')}`}
                    >
                        +{hidden.length}
                    </TooltipTrigger>
                    <TooltipContent className="max-w-64 tabular-nums">
                        {hidden.join(', ')}
                    </TooltipContent>
                </Tooltip>
            )}
        </div>
    );
}

/**
 * The Activity Calendar's activity picker: every activity in a table with a tick, its availability and its session start times.
 * A tick applies at once and the calendar updates behind the Sheet; nothing goes to the server. A change that would
 * hide every activity is refused, so the last ticked row cannot be cleared. Clicking a row toggles it, and the header
 * tick covers the rows that match the search. An unavailable activity cannot be ticked: it has no sessions, and its
 * live bookings always show, so it is never part of the filter. See docs/33-facilities/07-activities.md#activity-filter.
 */
export function ActivityPickerSheet({
    open,
    onOpenChange,
    activities,
    hidden,
    onHiddenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    activities: Activity[];
    hidden: number[];
    onHiddenChange: (hidden: number[]) => void;
}) {
    const [search, setSearch] = useState('');
    const available = activities.filter((activity) => activity.available);
    const allIds = available.map((activity) => activity.id);
    const rows = activities.filter((activity) =>
        matchesSearch(activity.name, search),
    );
    const rowIds = rows
        .filter((activity) => activity.available)
        .map((activity) => activity.id);
    const shownRows = rowIds.filter((id) => !hidden.includes(id));
    const allRowsShown =
        rowIds.length > 0 && shownRows.length === rowIds.length;
    const change = (changed: number[], show: boolean) => {
        const next = hiddenAfter(allIds, hidden, changed, show);

        if (next !== null) {
            onHiddenChange(next);
        }
    };
    const headerBlocked =
        allRowsShown && hiddenAfter(allIds, hidden, rowIds, false) === null;

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="data-[side=right]:sm:max-w-xl">
                <SheetHeader>
                    <SheetTitle>Activities</SheetTitle>
                    <SheetDescription>
                        Tick the activities to show on the calendar. This
                        browser remembers your choice.
                    </SheetDescription>
                </SheetHeader>

                <div className="flex flex-1 flex-col gap-3 overflow-y-auto px-4">
                    <InputGroup>
                        <InputGroupAddon>
                            <Search />
                        </InputGroupAddon>
                        <InputGroupInput
                            type="search"
                            placeholder="Search activities"
                            aria-label="Search activities"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </InputGroup>

                    <div className="rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-10">
                                        <Checkbox
                                            aria-label={
                                                allRowsShown
                                                    ? 'Hide these activities'
                                                    : 'Show these activities'
                                            }
                                            checked={allRowsShown}
                                            indeterminate={
                                                shownRows.length > 0 &&
                                                !allRowsShown
                                            }
                                            disabled={
                                                rowIds.length === 0 ||
                                                headerBlocked
                                            }
                                            onCheckedChange={() =>
                                                change(rowIds, !allRowsShown)
                                            }
                                        />
                                    </TableHead>
                                    <TableHead>Activity</TableHead>
                                    <TableHead>Sessions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={3}
                                            className="py-6 text-center text-muted-foreground"
                                        >
                                            No activities match.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {rows.map((activity) => {
                                    const shown =
                                        activity.available &&
                                        !hidden.includes(activity.id);
                                    const locked =
                                        !activity.available ||
                                        (shown &&
                                            hiddenAfter(
                                                allIds,
                                                hidden,
                                                [activity.id],
                                                false,
                                            ) === null);

                                    return (
                                        <TableRow
                                            key={activity.id}
                                            data-state={
                                                shown ? 'selected' : undefined
                                            }
                                            className={
                                                activity.available
                                                    ? 'cursor-pointer'
                                                    : 'text-muted-foreground'
                                            }
                                            onClick={() =>
                                                !locked &&
                                                change([activity.id], !shown)
                                            }
                                        >
                                            <TableCell
                                                onClick={(event) =>
                                                    event.stopPropagation()
                                                }
                                            >
                                                <Checkbox
                                                    aria-label={`Show ${activity.name}`}
                                                    checked={shown}
                                                    disabled={locked}
                                                    title={
                                                        !activity.available
                                                            ? 'Unavailable: it has no sessions, and its bookings always show.'
                                                            : locked
                                                              ? 'At least one activity shows.'
                                                              : undefined
                                                    }
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        change(
                                                            [activity.id],
                                                            checked === true,
                                                        )
                                                    }
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium">
                                                        {activity.name}
                                                    </span>
                                                    {!activity.available && (
                                                        <Badge variant="outline">
                                                            <CircleOff data-icon="inline-start" />
                                                            Unavailable
                                                        </Badge>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <SessionTimes
                                                    sessions={activity.sessions}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </div>
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {available.length - hidden.length} of {available.length}{' '}
                        shown
                    </p>
                </div>

                <SheetFooter className="flex-row justify-between">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={hidden.length === 0}
                        onClick={() => onHiddenChange([])}
                    >
                        Show all
                    </Button>
                    <Button type="button" onClick={() => onOpenChange(false)}>
                        Done
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
