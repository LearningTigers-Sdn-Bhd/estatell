import { ListChecks } from 'lucide-react';
import { ActivityCrewCell } from '@/components/pms/facilities/activity-crew-cell';
import type { CrewItem } from '@/components/pms/facilities/activity-crew-cell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Slot = App.Data.Facilities.ActivitySlotData;

/**
 * The Activity Calendar's Day view: the sessions of one date, by activity and start time, with the places booked and
 * the guide and boat of each. The picks follow each activity's Needs a guide and Needs a boat; a column hides when no
 * session of the day needs it or has a pick. The list button opens the Session Sheet. It scrolls inside its own box
 * with the header kept in view, in the Timeline's `grid-*` colours.
 * See docs/33-facilities/07-activities.md#day-view.
 */
export function ActivityDayTable({
    slots,
    guides,
    boats,
    canAssign,
    onPick,
    onOpen,
}: {
    slots: Slot[];
    guides: CrewItem[];
    boats: CrewItem[];
    canAssign: boolean;
    onPick: (slot: Slot, guideId: number | null, boatId: number | null) => void;
    onOpen: (slot: Slot) => void;
}) {
    const showGuide = slots.some(
        (slot) => slot.needsGuide || slot.guideId !== null,
    );
    const showBoat = slots.some(
        (slot) => slot.needsBoat || slot.boatId !== null,
    );

    return (
        <div className="min-h-0 flex-1 overflow-auto overscroll-contain rounded-lg border border-grid-line bg-grid-surface">
            {/* A plain table, not `Table`: its own overflow box would stop the header sticking to this scroll box. */}
            <table className="w-full border-separate border-spacing-0 text-sm [&_td]:border-b [&_td]:border-grid-line [&_th]:border-b [&_th]:border-grid-line [&_tr:last-child>td]:border-b-0">
                <TableHeader className="sticky top-0 z-10 bg-grid-header [&_th]:text-grid-header-foreground">
                    <TableRow>
                        <TableHead>Time</TableHead>
                        <TableHead>Activity</TableHead>
                        <TableHead className="text-right">Booked</TableHead>
                        {showGuide && <TableHead>Guide</TableHead>}
                        {showBoat && <TableHead>Boat</TableHead>}
                        <TableHead className="w-12">
                            <span className="sr-only">Who is on it</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {slots.map((slot) => (
                        <TableRow
                            key={`${slot.facilityId}|${slot.startsAt}|${slot.endsAt}`}
                        >
                            <TableCell className="font-medium tabular-nums">
                                {slot.startsAt}–{slot.endsAt}
                            </TableCell>
                            <TableCell>
                                <div className="flex items-center gap-2">
                                    {slot.facility}
                                    {!slot.isSession && (
                                        <Badge variant="outline">
                                            Other time
                                        </Badge>
                                    )}
                                </div>
                            </TableCell>
                            <TableCell className="text-right">
                                <div className="flex flex-col items-end">
                                    <span
                                        className={
                                            slot.booked > slot.capacity
                                                ? 'font-medium text-warning tabular-nums'
                                                : 'tabular-nums'
                                        }
                                    >
                                        {slot.booked} / {slot.capacity}{' '}
                                        {slot.unit}
                                    </span>
                                    {slot.boatSeats !== null &&
                                        slot.booked > slot.boatSeats && (
                                            <span className="text-xs text-warning">
                                                Boat seats {slot.boatSeats}
                                            </span>
                                        )}
                                </div>
                            </TableCell>
                            {showGuide && (
                                <TableCell>
                                    <ActivityCrewCell
                                        label={`Guide for ${slot.facility} ${slot.startsAt}`}
                                        needed={slot.needsGuide}
                                        canAssign={canAssign}
                                        items={guides}
                                        pickedId={slot.guideId}
                                        className="w-44"
                                        onPick={(guideId) =>
                                            onPick(slot, guideId, slot.boatId)
                                        }
                                    />
                                </TableCell>
                            )}
                            {showBoat && (
                                <TableCell>
                                    <ActivityCrewCell
                                        label={`Boat for ${slot.facility} ${slot.startsAt}`}
                                        needed={slot.needsBoat}
                                        canAssign={canAssign}
                                        items={boats}
                                        pickedId={slot.boatId}
                                        className="w-48"
                                        onPick={(boatId) =>
                                            onPick(slot, slot.guideId, boatId)
                                        }
                                    />
                                </TableCell>
                            )}
                            <TableCell>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Who is on ${slot.facility} ${slot.startsAt}`}
                                    onClick={() => onOpen(slot)}
                                >
                                    <ListChecks />
                                </Button>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </table>
        </div>
    );
}
