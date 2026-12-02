import { Link } from '@inertiajs/react';
import { Baby, UserRound } from 'lucide-react';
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
import { show as reservationShow } from '@/routes/reservations';

type Row = App.Data.Facilities.ActivitySessionRowData;
/** The places of a session: how many are booked of how many. */
type Places = { booked: number; capacity: number; unit: string };

/**
 * "4 of 25 people booked, 3 from rooms and 1 non-room." as a plain sentence, with no middle dots. Without the split
 * (while the bookings load) it stops after the places: "4 of 25 people booked."
 */
export function placesLine(
    slot: Places,
    split: { fromRooms: number; nonRoom: number } | null,
): string {
    if (slot.booked === 0) {
        return `No one booked yet. ${slot.capacity} places open.`;
    }

    const booked = `${slot.booked} of ${slot.capacity} ${slot.unit} booked`;

    if (slot.booked > slot.capacity) {
        return `${booked}, ${slot.booked - slot.capacity} over.`;
    }

    if (split === null) {
        return `${booked}.`;
    }

    if (split.nonRoom === 0) {
        return `${booked}, all from rooms.`;
    }

    if (split.fromRooms === 0) {
        return `${booked}, all non-room.`;
    }

    return `${booked}, ${split.fromRooms} from rooms and ${split.nonRoom} non-room.`;
}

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
 * adults and children. Used by the Activity Calendar's Session Sheet and the Timeline's day Sheet.
 * See docs/33-facilities/07-activities.md#session-sheet.
 */
export function SessionBookingsTable({ rows }: { rows: Row[] }) {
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
                    {rows.map((row) => (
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
                                adults={rows.reduce(
                                    (sum, row) => sum + row.adults,
                                    0,
                                )}
                                children={rows.reduce(
                                    (sum, row) => sum + row.children,
                                    0,
                                )}
                            />
                        </TableCell>
                    </TableRow>
                </TableFooter>
            </Table>
        </div>
    );
}
