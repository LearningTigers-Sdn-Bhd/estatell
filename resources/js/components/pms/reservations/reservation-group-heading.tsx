import { ChevronRight } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * The heading of a group in Cards and List: its name, "(continued)" when it started on an earlier page, and the size of
 * the whole group. It folds the group's cards or rows on this page with no request.
 */
export function ReservationGroupHeading({
    group,
    folded,
    onToggle,
}: {
    group: App.Data.Reservations.ReservationGroupData;
    folded: boolean;
    onToggle: () => void;
}) {
    return (
        <button
            type="button"
            aria-expanded={!folded}
            onClick={onToggle}
            className="flex items-center gap-2 rounded text-left text-sm font-semibold outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
        >
            <ChevronRight
                aria-hidden
                className={cn(
                    'size-4 shrink-0 text-muted-foreground transition-transform motion-reduce:transition-none',
                    !folded && 'rotate-90',
                )}
            />
            <span>
                {group.label}
                {group.isContinued && ' (continued)'}
            </span>
            <span className="text-xs font-normal text-muted-foreground tabular-nums">
                {group.count}{' '}
                {group.count === 1 ? 'reservation' : 'reservations'}
            </span>
        </button>
    );
}
