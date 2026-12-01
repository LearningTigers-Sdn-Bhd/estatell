import { Package, TriangleAlert, Users } from 'lucide-react';
import type { CrewItem } from '@/components/pms/facilities/activity-crew-cell';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

type Slot = App.Data.Facilities.ActivitySlotData;

/** "Wed 14 Oct" for a `Y-m-d` date. */
function dayLabel(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

/**
 * The warnings of a session: missing crew the activity needs, and a boat with fewer seats than the people booked. An
 * empty session never warns.
 */
export function sessionWarnings(slot: Slot): string[] {
    if (slot.bookings === 0) {
        return [];
    }

    return [
        slot.needsGuide && slot.guideId === null ? 'No guide' : null,
        slot.needsBoat && slot.boatId === null ? 'No boat' : null,
        slot.boatSeats !== null && slot.booked > slot.boatSeats
            ? `Boat seats ${slot.boatSeats}`
            : null,
    ].filter((warning): warning is string => warning !== null);
}

/**
 * One session on the Activity Calendar's Week view: the activity, its times, the places booked against How many, the
 * guide and boat, and the warnings. A button that opens the Session Sheet. See
 * docs/33-facilities/07-activities.md#week-view.
 */
export function ActivitySessionCard({
    slot,
    guides,
    boats,
    onOpen,
}: {
    slot: Slot;
    guides: CrewItem[];
    boats: CrewItem[];
    onOpen: () => void;
}) {
    const over = slot.booked > slot.capacity;
    const full = slot.booked === slot.capacity;
    const crew = [
        guides.find((guide) => guide.id === slot.guideId)?.label,
        boats.find((boat) => boat.id === slot.boatId)?.label.split(' · ')[0],
    ].filter(Boolean);
    const warnings = sessionWarnings(slot);
    const UnitIcon = slot.bookedBy === 'person' ? Users : Package;

    return (
        <button
            type="button"
            onClick={onOpen}
            aria-label={`${slot.facility}, ${dayLabel(slot.date)} ${slot.startsAt}, ${slot.booked} of ${slot.capacity} ${slot.unit}${warnings.length > 0 ? `, ${warnings.join(', ')}` : ''}`}
            className={cn(
                'flex w-full flex-col gap-0.5 rounded-lg border bg-card p-2 text-left text-sm outline-none hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50',
                slot.bookings === 0 && 'text-muted-foreground',
            )}
        >
            <span className="font-medium break-words text-foreground">
                {slot.facility}
            </span>
            <span className="text-xs tabular-nums">
                {slot.startsAt}–{slot.endsAt}
            </span>
            {!slot.isSession && (
                <Badge variant="outline" className="w-fit">
                    Other time
                </Badge>
            )}
            <span
                className={cn(
                    'flex items-center gap-1 tabular-nums',
                    (over || full) && 'font-medium text-warning',
                )}
            >
                <UnitIcon aria-hidden className="size-3.5 shrink-0" />
                {slot.booked} / {slot.capacity}
                {full && ' · Full'}
            </span>
            {crew.length > 0 && (
                <span className="truncate text-xs">{crew.join(' · ')}</span>
            )}
            {warnings.map((warning) => (
                <span
                    key={warning}
                    className="flex items-center gap-1 text-xs font-medium text-warning"
                >
                    <TriangleAlert aria-hidden className="size-3" />
                    {warning}
                </span>
            ))}
        </button>
    );
}
