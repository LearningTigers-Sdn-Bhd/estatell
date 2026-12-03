import { Link } from '@inertiajs/react';
import { Baby, ChevronDown, ChevronRight, UserRound } from 'lucide-react';
import { useState } from 'react';
import { StatusBadge } from '@/components/pms/status-badge';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { show as eventShow } from '@/routes/events';
import { cn } from '@/lib/utils';
import { show as reservationShow } from '@/routes/reservations';
import { paxOf } from './session-groups';
import type { SessionGroup } from './session-groups';

type Row = App.Data.Facilities.ActivitySessionRowData;
/** "29 Nov – 3 Dec", or "1 – 2 Dec" inside one month, for `Y-m-d` dates. */
function stayLabel(from: string, to: string): string {
    const format = (date: string, options: Intl.DateTimeFormatOptions) =>
        new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
            ...options,
            timeZone: 'UTC',
        });
    const end = format(to, { day: 'numeric', month: 'short' });

    if (from === to) {
        return end;
    }

    return from.slice(0, 7) === to.slice(0, 7)
        ? `${format(from, { day: 'numeric' })} – ${end}`
        : `${format(from, { day: 'numeric', month: 'short' })} – ${end}`;
}

/** Adults and children as icons with counts: the Pax cell and the total row. */
function Pax({ adults, children }: { adults: number; children: number }) {
    return (
        <span
            className="inline-flex items-center gap-3 tabular-nums"
            aria-label={`${adults} adults, ${children} children`}
        >
            <span className="inline-flex items-center gap-1">
                <UserRound className="size-4 text-muted-foreground" />
                {adults}
            </span>
            <span className="inline-flex items-center gap-1">
                <Baby className="size-4 text-muted-foreground" />
                {children}
            </span>
        </span>
    );
}

function BookingRow({ row }: { row: Row }) {
    const href =
        row.reservationId !== null
            ? reservationShow.url({ reservation: row.reservationId })
            : row.eventId !== null
              ? eventShow.url({ event: row.eventId })
              : null;
    const isEvent = row.eventId !== null;

    return (
        <TableRow className="align-top">
            <TableCell>
                <div className="flex flex-col items-start gap-1">
                    {href ? (
                        <Link
                            href={href}
                            className="font-medium hover:underline"
                        >
                            {row.owner}
                        </Link>
                    ) : (
                        <span className="font-medium">{row.owner}</span>
                    )}
                    <span className="text-muted-foreground">
                        {row.bookingNumber}
                    </span>
                    {row.private && <Badge variant="outline">Private</Badge>}
                </div>
            </TableCell>
            <TableCell>
                {isEvent ? (
                    <Badge variant="outline">Non-room</Badge>
                ) : row.rooms === null ? (
                    <span className="text-muted-foreground">No room yet</span>
                ) : (
                    `${row.rooms.includes(',') ? 'Rooms' : 'Room'} ${row.rooms}`
                )}
            </TableCell>
            <TableCell>
                <Pax adults={row.adults} children={row.children} />
            </TableCell>
            <TableCell className="tabular-nums">{row.phone ?? '—'}</TableCell>
            <TableCell>
                <div className="flex flex-col gap-1">
                    <span className="tabular-nums">
                        {row.stayFrom && row.stayTo
                            ? stayLabel(row.stayFrom, row.stayTo)
                            : '—'}
                    </span>
                    {row.inHouse && (
                        <span className="text-muted-foreground">In house</span>
                    )}
                </div>
            </TableCell>
            <TableCell className="max-w-64 whitespace-normal">
                <div className="flex flex-col gap-1">
                    {row.notes && <span>{row.notes}</span>}
                    {row.eventNotes && <span>Event: {row.eventNotes}</span>}
                    {row.dietary && (
                        <span className="text-warning">
                            Dietary: {row.dietary}
                        </span>
                    )}
                    {row.package && <span>Package: {row.package}</span>}
                </div>
            </TableCell>
            <TableCell>
                <StatusBadge status={row.status} />
            </TableCell>
        </TableRow>
    );
}

/**
 * Who is booked on a session, room and non-room bookings alike, with the same columns on every row and a Total of
 * adults and children. Used by the Activity Calendar's Session Sheet (`rows`, one session) and the Timeline's day
 * Sheet (`groups`, one group row for each session). A group with bookings folds from its row, open at first; a group
 * with none has no chevron and no rows. Folding is not remembered.
 * See docs/33-facilities/07-activities.md#session-sheet and docs/33-facilities/05-timeline-and-report.md#day-sheet.
 */
export function SessionBookingsTable({
    rows,
    groups,
}: {
    rows?: Row[];
    groups?: SessionGroup[];
}) {
    const [folded, setFolded] = useState<ReadonlySet<string>>(new Set());
    const allRows = groups
        ? groups.flatMap((group) => group.rows)
        : (rows ?? []);
    const total = paxOf(allRows);
    const toggle = (key: string) =>
        setFolded((current) => {
            const next = new Set(current);

            if (!next.delete(key)) {
                next.add(key);
            }

            return next;
        });

    return (
        <div className="rounded-lg border">
            {/* Each column keeps a minimum width; the table scrolls sideways instead of squeezing. */}
            <Table className="min-w-max">
                <TableHeader>
                    <TableRow>
                        <TableHead className="min-w-40">Booking</TableHead>
                        <TableHead className="min-w-28">Type</TableHead>
                        <TableHead className="min-w-24">Pax</TableHead>
                        <TableHead className="min-w-36">Phone</TableHead>
                        <TableHead className="min-w-32">Stay</TableHead>
                        <TableHead className="min-w-48">Remarks</TableHead>
                        <TableHead className="min-w-28">Status</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {groups
                        ? groups.map((group) => (
                              <SessionGroupRows
                                  key={group.key}
                                  group={group}
                                  folded={folded.has(group.key)}
                                  onToggle={() => toggle(group.key)}
                              />
                          ))
                        : allRows.map((row) => (
                              <BookingRow key={row.id} row={row} />
                          ))}
                </TableBody>
                <TableFooter>
                    <TableRow>
                        <TableCell colSpan={2} className="font-medium">
                            Total
                        </TableCell>
                        <TableCell colSpan={5}>
                            <Pax
                                adults={total.adults}
                                children={total.children}
                            />
                        </TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </div>
    );
}

/** A session's group row, then its bookings unless it is folded. */
function SessionGroupRows({
    group,
    folded,
    onToggle,
}: {
    group: SessionGroup;
    folded: boolean;
    onToggle: () => void;
}) {
    const foldable = group.rows.length > 0;
    const Chevron = folded ? ChevronRight : ChevronDown;
    const heading = (
        <span
            className={cn(
                'flex min-w-0 flex-1 items-center gap-4',
                group.over && 'text-warning',
            )}
        >
            {group.time && (
                <span className="shrink-0 tabular-nums">{group.time}</span>
            )}
            <span className="truncate font-normal">{group.heading}</span>
        </span>
    );

    return (
        <>
            <TableRow className="bg-muted/50 hover:bg-muted/50">
                <TableCell colSpan={7} className="p-0">
                    {foldable ? (
                        <button
                            type="button"
                            aria-expanded={!folded}
                            className="flex w-full items-center gap-2 px-2 py-2 text-left font-medium outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                            onClick={onToggle}
                        >
                            <Chevron aria-hidden className="size-4 shrink-0" />
                            {heading}
                            {folded && (
                                <Pax
                                    adults={group.adults}
                                    children={group.children}
                                />
                            )}
                        </button>
                    ) : (
                        <div className="flex items-center gap-2 py-2 pr-2 pl-8 text-muted-foreground">
                            {heading}
                        </div>
                    )}
                </TableCell>
            </TableRow>
            {!folded &&
                group.rows.map((row) => <BookingRow key={row.id} row={row} />)}
        </>
    );
}
