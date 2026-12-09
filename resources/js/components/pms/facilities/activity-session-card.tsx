import {
    Anchor,
    Package,
    Sailboat,
    TriangleAlert,
    UserRound,
    Users,
} from 'lucide-react';
import type { CrewItem } from '@/components/pms/facilities/activity-crew-cell';
import { TONE_BAR_CLASSES } from '@/components/pms/tone-bar';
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
 * The colour of a session card, as the Timeline's stay bars: `info` with bookings and places left, `warning` when full,
 * `danger` when over How many. An empty session has none and stays a plain card.
 */
export function sessionTone(
    slot: Pick<Slot, 'booked' | 'bookings' | 'capacity'>,
): App.Enums.Tone | null {
    if (slot.booked > slot.capacity) {
        return 'danger';
    }

    if (slot.booked > 0 && slot.booked === slot.capacity) {
        return 'warning';
    }

    return slot.bookings > 0 ? 'info' : null;
}

/**
 * One session on the Activity Calendar's Week view: the activity, its times, the places booked against How many, the
 * guide, boatman and boat, and the warnings. A button that opens the Session Sheet. A session with bookings takes the Timeline
 * bar colours of its `sessionTone()`: a flat 4px strip along the top (a thick border would bend round the rounded corners), a 1px border and a tint. See docs/33-facilities/07-activities.md#week-view.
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
    /** Opens the Session Sheet. Left out without `viewSessionGuests`. */
    onOpen?: () => void;
}) {
    const over = slot.booked > slot.capacity;
    const full = slot.booked === slot.capacity;
    const guide = guides.find((one) => one.id === slot.guideId)?.label;
    const boatman = guides.find((one) => one.id === slot.boatmanId)?.label;
    // The boat's label is "Kingfisher (10 seats)": the card shows the name only.
    const boat = boats
        .find((one) => one.id === slot.boatId)
        ?.label.split(' (')[0];
    const warnings = sessionWarnings(slot);
    const UnitIcon = slot.bookedBy === 'person' ? Users : Package;
    const tone = sessionTone(slot);
    const toneClasses = tone === null ? null : TONE_BAR_CLASSES[tone];

    const className = cn(
        'relative isolate flex w-full flex-col gap-0.5 overflow-hidden rounded-lg border bg-card p-2 text-left text-sm',
        onOpen &&
            'outline-none hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50',
        toneClasses && ['bg-background', toneClasses.border],
        slot.bookings === 0 && 'text-muted-foreground',
    );
    const label = `${slot.facility}, ${dayLabel(slot.date)} ${slot.startsAt}, ${slot.booked} of ${slot.capacity} ${slot.unit}${warnings.length > 0 ? `, ${warnings.join(', ')}` : ''}`;
    const content = (
        <>
            {toneClasses && (
                <>
                    <span
                        aria-hidden
                        className={cn(
                            'absolute inset-0 -z-10',
                            toneClasses.tint,
                        )}
                    />
                    <span
                        aria-hidden
                        className={cn(
                            'absolute inset-x-0 top-0 h-1',
                            toneClasses.strip,
                        )}
                    />
                </>
            )}
            <span className="font-medium break-words text-foreground">
                {slot.facility}
            </span>
            {/* The times and the places share one line, so a card is two lines when it has nothing else to say. */}
            <span className="flex flex-wrap items-center justify-between gap-x-2 text-xs tabular-nums">
                <span>
                    {slot.startsAt}–{slot.endsAt}
                </span>
                <span
                    className={cn(
                        'flex items-center gap-1',
                        (over || full) && 'font-medium text-warning',
                    )}
                >
                    <UnitIcon aria-hidden className="size-3.5 shrink-0" />
                    {slot.booked} / {slot.capacity}
                    {full && <span>Full</span>}
                </span>
            </span>
            {!slot.isSession && (
                <Badge variant="outline" className="w-fit">
                    Other time
                </Badge>
            )}
            {(guide || boatman || boat) && (
                <span className="flex flex-wrap items-center gap-x-2 text-xs">
                    {guide && (
                        <span className="flex min-w-0 items-center gap-1">
                            <UserRound
                                aria-label="Guide"
                                className="size-3.5 shrink-0"
                            />
                            <span className="truncate">{guide}</span>
                        </span>
                    )}
                    {boatman && (
                        <span className="flex min-w-0 items-center gap-1">
                            <Anchor
                                aria-label="Boatman"
                                className="size-3.5 shrink-0"
                            />
                            <span className="truncate">{boatman}</span>
                        </span>
                    )}
                    {boat && (
                        <span className="flex min-w-0 items-center gap-1">
                            <Sailboat
                                aria-label="Boat"
                                className="size-3.5 shrink-0"
                            />
                            <span className="truncate">{boat}</span>
                        </span>
                    )}
                </span>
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
        </>
    );

    // Without `viewSessionGuests` the card opens no Session Sheet, so it is not a button.
    return onOpen ? (
        <button
            type="button"
            onClick={onOpen}
            aria-label={label}
            className={className}
        >
            {content}
        </button>
    ) : (
        <div role="group" aria-label={label} className={className}>
            {content}
        </div>
    );
}
