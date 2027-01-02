import {
    BedSingle,
    Banknote,
    BedDouble,
    Bus,
    CalendarPlus,
    ChartPie,
    Circle,
    CreditCard,
    History,
    Mail,
    MessageSquareText,
    Pencil,
    Receipt,
    Ship,
    UserCheck,
    UserPlus,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import {
    PaginationFooter,
    toPaginationData,
} from '@/components/pms/pagination-footer';
import { formatBusinessDay } from '@/lib/business-date';

type Activity = App.Data.Reservations.ReservationActivityData;

const kindIcons: Record<string, LucideIcon> = {
    'reservation.created': CalendarPlus,
    'reservation.unit_added': BedDouble,
    'reservation.room_assigned': BedDouble,
    'reservation.bed_assigned': BedDouble,
    'reservation.guest_attached': UserPlus,
    'reservation.add_on_added': Receipt,
    'reservation.add_on_removed': Receipt,
    'reservation.extra_bed_assigned': BedSingle,
    'reservation.extra_bed_changed': BedSingle,
    'reservation.extra_bed_removed': BedSingle,
    'reservation.group_updated': Pencil,
    'reservation.booking_source_updated': Pencil,
    'reservation.external_reference_updated': Pencil,
    'reservation.sales_person_updated': UserCheck,
    'reservation.market_segment_updated': ChartPie,
    'reservation.remarks_updated': MessageSquareText,
    'reservation.boat_trip_set': Ship,
    'reservation.boat_trip_cleared': Ship,
    'reservation.boat_trip_ticked': Ship,
    'reservation.transfer_set': Bus,
    'reservation.transfer_cleared': Bus,
    'reservation.transfer_assigned': Bus,
    'reservation.transfer_ticked': Bus,
    'reservation.transfer_note_set': Bus,
    'guest_email.sent': Mail,
};

function iconFor(kind: string | null): LucideIcon {
    if (kind === null) {
        return Circle;
    }

    if (kind.startsWith('payment.')) {
        return Banknote;
    }

    if (kind.startsWith('folio.')) {
        return CreditCard;
    }

    return kindIcons[kind] ?? Circle;
}

/**
 * `createdAt` comes in the property time zone (`2026-10-14T20:00:00+08:00`). Reading the parts from the string, not
 * through `Date`, keeps the text the same on the server and in a browser set to another time zone.
 */
function dayOf(createdAt: string): string {
    return formatBusinessDay(createdAt.slice(0, 10));
}

function timeOf(createdAt: string): string {
    return createdAt.slice(11, 16);
}

/**
 * The Activity logs tab: the reservation's log, newest first, grouped by day with a dot on a thin line.
 */
export function ActivityTab({
    activity,
}: {
    activity: Illuminate.LengthAwarePaginator<number, Activity>;
}) {
    if (activity.data.length === 0) {
        return <EmptyState icon={History} title="No activity yet" />;
    }

    const days = [
        ...Map.groupBy(activity.data, (entry) => dayOf(entry.createdAt)),
    ];

    return (
        <div className="flex flex-col gap-4">
            <h2 className="ps-3 pt-2 font-heading text-base font-medium">
                Activity logs
            </h2>
            <div className="flex flex-col gap-5 ps-3">
                {days.map(([day, entries]) => (
                    <section key={day} className="flex flex-col gap-3">
                        <h3 className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                            {day}
                        </h3>
                        <ol className="flex flex-col border-s">
                            {entries.map((entry) => {
                                const Icon = iconFor(entry.kind);

                                return (
                                    <li
                                        key={entry.id}
                                        className="relative flex flex-col gap-0.5 ps-8 pb-4 last:pb-0"
                                    >
                                        <span
                                            aria-hidden
                                            className="absolute start-0 top-0 flex size-6 -translate-x-1/2 items-center justify-center rounded-full bg-muted text-muted-foreground ring-4 ring-card"
                                        >
                                            <Icon className="size-3.5" />
                                        </span>
                                        <div className="flex items-baseline justify-between gap-3 pe-3">
                                            <p className="text-sm">
                                                {entry.text}
                                            </p>
                                            <time
                                                dateTime={entry.createdAt}
                                                className="shrink-0 text-xs text-muted-foreground tabular-nums"
                                            >
                                                {timeOf(entry.createdAt)}
                                            </time>
                                        </div>
                                        {entry.reason && (
                                            <p className="text-sm text-muted-foreground">
                                                {entry.reason}
                                            </p>
                                        )}
                                        <p className="text-xs text-muted-foreground">
                                            {entry.causerName ?? 'System'}
                                        </p>
                                    </li>
                                );
                            })}
                        </ol>
                    </section>
                ))}
            </div>
            <PaginationFooter pagination={toPaginationData(activity.meta)} />
        </div>
    );
}
