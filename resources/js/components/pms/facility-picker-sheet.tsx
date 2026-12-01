import { ChevronRight, CircleOff, Search } from 'lucide-react';
import { Fragment, useState } from 'react';
import { hiddenAfter, matchesSearch } from '@/components/pms/facility-filter';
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
import { cn } from '@/lib/utils';

type Activity = App.Data.Facilities.FacilityFilterOptionData;

/** The words of a filter: `label` ("Activities") names the field and the Sheet, `itemLabel` ("Activity") the column. */
export type FacilityFilterCopy = {
    label: string;
    itemLabel: string;
    /** The field's text while nothing is hidden, for example "All activities". */
    allLabel: string;
    sheetDescription: string;
};

/** The groups of a picker with both kinds, in order. */
const GROUPS: { kind: App.Enums.FacilityKind; label: string }[] = [
    { kind: 'activity', label: 'Activities' },
    { kind: 'facility', label: 'Facilities' },
];

/**
 * A kind's row that opens and closes its items, like the amenity picker's category row. It stays open while a search
 * is on.
 */
function GroupRow({
    name,
    count,
    open,
    disabled,
    onToggle,
}: {
    name: string;
    count: string;
    open: boolean;
    disabled: boolean;
    onToggle: () => void;
}) {
    return (
        <TableRow className="bg-muted/50 hover:bg-muted/50">
            <TableCell colSpan={3} className="p-0">
                <button
                    type="button"
                    aria-expanded={open}
                    disabled={disabled}
                    onClick={onToggle}
                    className="flex w-full items-center gap-2 p-2 text-left font-medium"
                >
                    <ChevronRight
                        aria-hidden
                        className={cn(
                            'size-4 text-muted-foreground transition-transform',
                            open && 'rotate-90',
                        )}
                    />
                    {name}
                    <span className="font-normal text-muted-foreground tabular-nums">
                        ({count})
                    </span>
                </button>
            </TableCell>
        </TableRow>
    );
}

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
 * The picker of the activity and facility filter: every item in a table with a tick, grouped by kind (`grouped`), its
 * availability and its session start times. A tick applies at once and the page updates behind the Sheet. A change that
 * would hide every item is refused, so the last ticked row cannot be cleared. Clicking a row toggles it, and the header
 * tick covers the rows that match the search. An unavailable item cannot be ticked unless `pickUnavailable` is set: on
 * the calendar it has no sessions and its live bookings always show. See docs/33-facilities/07-activities.md#activity-filter.
 */
export function FacilityPickerSheet({
    open,
    onOpenChange,
    items: activities,
    hidden,
    onHiddenChange,
    copy,
    grouped = false,
    pickUnavailable = false,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    items: Activity[];
    hidden: number[];
    onHiddenChange: (hidden: number[]) => void;
    copy: FacilityFilterCopy;
    grouped?: boolean;
    pickUnavailable?: boolean;
}) {
    const [search, setSearch] = useState('');
    const [closed, setClosed] = useState<App.Enums.FacilityKind[]>([]);
    const noun = copy.label.toLowerCase();
    const pickable = (activity: Activity) =>
        pickUnavailable || activity.available;
    const available = activities.filter(pickable);
    const allIds = available.map((activity) => activity.id);
    const rows = activities.filter((activity) =>
        matchesSearch(activity.name, search),
    );
    const rowIds = rows.filter(pickable).map((activity) => activity.id);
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

    const renderRow = (activity: Activity) => {
        const shown = pickable(activity) && !hidden.includes(activity.id);
        const locked =
            !pickable(activity) ||
            (shown &&
                hiddenAfter(allIds, hidden, [activity.id], false) === null);

        return (
            <TableRow
                key={activity.id}
                data-state={shown ? 'selected' : undefined}
                className={
                    pickable(activity)
                        ? 'cursor-pointer'
                        : 'text-muted-foreground'
                }
                onClick={() => !locked && change([activity.id], !shown)}
            >
                <TableCell onClick={(event) => event.stopPropagation()}>
                    <Checkbox
                        aria-label={`Show ${activity.name}`}
                        checked={shown}
                        disabled={locked}
                        title={
                            !pickable(activity)
                                ? 'Unavailable: it has no sessions, and its bookings always show.'
                                : locked
                                  ? 'At least one stays shown.'
                                  : undefined
                        }
                        onCheckedChange={(checked) =>
                            change([activity.id], checked === true)
                        }
                    />
                </TableCell>
                <TableCell>
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{activity.name}</span>
                        {!activity.available && (
                            <Badge variant="outline">
                                <CircleOff data-icon="inline-start" />
                                Unavailable
                            </Badge>
                        )}
                    </div>
                </TableCell>
                <TableCell>
                    <SessionTimes sessions={activity.sessions} />
                </TableCell>
            </TableRow>
        );
    };

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent className="data-[side=right]:sm:max-w-3xl">
                <SheetHeader>
                    <SheetTitle>{copy.label}</SheetTitle>
                    <SheetDescription>{copy.sheetDescription}</SheetDescription>
                </SheetHeader>

                <div className="flex flex-1 flex-col gap-3 overflow-y-auto px-4">
                    <InputGroup>
                        <InputGroupAddon>
                            <Search />
                        </InputGroupAddon>
                        <InputGroupInput
                            type="search"
                            placeholder={`Search ${noun}`}
                            aria-label={`Search ${noun}`}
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
                                                    ? `Hide these ${noun}`
                                                    : `Show these ${noun}`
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
                                    <TableHead>{copy.itemLabel}</TableHead>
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
                                            No {noun} match.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {grouped
                                    ? GROUPS.map((group) => {
                                          const members = rows.filter(
                                              (activity) =>
                                                  activity.kind === group.kind,
                                          );

                                          if (members.length === 0) {
                                              return null;
                                          }

                                          const open =
                                              search !== '' ||
                                              !closed.includes(group.kind);

                                          return (
                                              <Fragment key={group.kind}>
                                                  <GroupRow
                                                      name={group.label}
                                                      count={`${members.filter((activity) => pickable(activity) && !hidden.includes(activity.id)).length} of ${members.length}`}
                                                      open={open}
                                                      disabled={search !== ''}
                                                      onToggle={() =>
                                                          setClosed((current) =>
                                                              current.includes(
                                                                  group.kind,
                                                              )
                                                                  ? current.filter(
                                                                        (
                                                                            kind,
                                                                        ) =>
                                                                            kind !==
                                                                            group.kind,
                                                                    )
                                                                  : [
                                                                        ...current,
                                                                        group.kind,
                                                                    ],
                                                          )
                                                      }
                                                  />
                                                  {open &&
                                                      members.map(renderRow)}
                                              </Fragment>
                                          );
                                      })
                                    : rows.map(renderRow)}
                            </TableBody>
                        </Table>
                    </div>
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {available.length - hidden.length} of {available.length}{' '}
                        shown
                    </p>
                </div>

                <SheetFooter className="flex-row justify-between border-t bg-muted/50">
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
