import { Link } from '@inertiajs/react';
import {
    Baby,
    Bus,
    Check,
    Clock,
    Ellipsis,
    Undo2,
    TriangleAlert,
    User,
    X,
} from 'lucide-react';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { TransferRun } from '@/lib/transfer-runs';
import { transfers as reservationTransfers } from '@/routes/reservations';
import { TransferNoteField } from './transfer-note-field';
import { transferTickWord } from './transfer-tick-dialog';

type Row = App.Data.Transfers.TransferRunRowData;

/** One group of the List tab: a stored van run, or the transfers with no van yet. */
export type TransferGroup =
    | {
          kind: 'run';
          key: string;
          rows: Row[];
          run: TransferRun<Row>;
          vehicleLabel: string;
          driverLabel: string | null;
          guideLabel: string | null;
          /** The subcontractor the driver works for: "Outsourced: Kina Tours". */
          outsourcedBy: string | null;
      }
    | { kind: 'no_van'; key: string; rows: Row[] };

/**
 * "Part 2 of 2 · Handover: Mile 32 Shell station" on a transfer in parts, so each driver knows where the guests come
 * from. See docs/24-transportation/11-multi-leg-transfers.md.
 */
function PartLine({ row }: { row: Row }) {
    if (row.partCount < 2 && row.handoverNote === null) {
        return null;
    }

    return (
        <span className="block text-xs text-muted-foreground">
            {[
                row.partCount > 1
                    ? `Part ${row.part} of ${row.partCount}`
                    : null,
                row.handoverNote ? `Handover: ${row.handoverNote}` : null,
            ]
                .filter(Boolean)
                .join(' · ')}
        </span>
    );
}

/** Adults and children as icons with counts, as on Boat Trips. */
function PaxIcons({ row }: { row: Row }) {
    return (
        <span className="flex shrink-0 items-center gap-3 text-sm tabular-nums">
            <span
                className="flex items-center gap-1"
                aria-label={`${row.adults} ${row.adults === 1 ? 'adult' : 'adults'}`}
            >
                <User aria-hidden className="size-4" />
                {row.adults}
            </span>
            <span
                className="flex items-center gap-1"
                aria-label={`${row.children} ${row.children === 1 ? 'child' : 'children'}`}
            >
                <Baby aria-hidden className="size-4" />
                {row.children}
            </span>
        </span>
    );
}

/** A no van row mixes directions and times, so the Trip says both: "In · 12:30" on the phone card; the table cell uses two lines. */
function tripText(row: Row): string {
    return `${row.direction === 'in' ? 'In' : 'Out'} · ${row.pickupTime}`;
}

function guestName(row: Row): string {
    return row.guest ?? row.reference;
}

/**
 * One group of the Transfers List tab, built like a Boat Trips sailing: a two-line header (direction, times and route;
 * van and driver), the seats badge and the run's ⋯ menu, then one row per room with its note and Arrived or Left tick.
 * The No van yet group lists the transfers on no run, each with Put on a van. At phone width the rows become a card
 * list. See docs/24-transportation/09-transfers-page.md#list-tab.
 */
export function TransferRunGroup({
    group,
    selected,
    onSelect,
    canManage,
    onTick,
    onChangeRun,
    onRemoveRun,
    onPutOnVan,
}: {
    group: TransferGroup;
    selected: Set<number>;
    onSelect: (ids: number[], on: boolean) => void;
    canManage: boolean;
    onTick: (row: Row, ticked: boolean) => void;
    onChangeRun: () => void;
    onRemoveRun: () => void;
    onPutOnVan: (row: Row) => void;
}) {
    const isRun = group.kind === 'run';
    const ids = group.rows.map((row) => row.id);
    const pickedCount = ids.filter((id) => selected.has(id)).length;
    const pax = group.rows.reduce((sum, row) => sum + row.pax, 0);
    const direction = group.rows[0]?.direction ?? 'in';
    const tickHeading = direction === 'out' ? 'Left' : 'Arrived';
    const title = isRun
        ? `${group.rows[0].directionLabel} · ${group.run.pickupTime}${group.run.endsAt ? ` → ${group.run.endsAt}` : ''}`
        : 'No van yet: follow up';
    const end = (row: Row) =>
        isRun ? (
            <TickEnd row={row} canTick={canManage} onTick={onTick} />
        ) : canManage ? (
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => onPutOnVan(row)}
            >
                <Bus data-icon="inline-start" />
                Put on a van
            </Button>
        ) : null;

    return (
        <section className="flex flex-col overflow-hidden rounded-lg border">
            <div className="flex items-start gap-3 bg-muted/50 px-3 py-2">
                {(canManage || !isRun) && (
                    <span className="flex h-5 w-4 shrink-0 items-center">
                        {!isRun && !canManage ? (
                            <TriangleAlert
                                aria-hidden
                                className="size-4 text-warning"
                            />
                        ) : (
                            <Checkbox
                                aria-label={`Select all rows in ${title}`}
                                checked={pickedCount === ids.length}
                                indeterminate={
                                    pickedCount > 0 && pickedCount < ids.length
                                }
                                onCheckedChange={(on) => onSelect(ids, on)}
                            />
                        )}
                    </span>
                )}
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <div className="flex flex-wrap items-baseline gap-x-3">
                        <h2 className="flex items-center gap-2 text-sm font-medium">
                            {!isRun && canManage && (
                                <TriangleAlert
                                    aria-hidden
                                    className="size-4 text-warning"
                                />
                            )}
                            {title}
                        </h2>
                        {isRun && (
                            <span className="text-sm text-muted-foreground">
                                {group.run.routeName}
                            </span>
                        )}
                    </div>
                    {isRun && (
                        <p className="flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground">
                            <span>
                                {group.vehicleLabel} ·{' '}
                                {group.driverLabel
                                    ? `Driver: ${group.driverLabel}`
                                    : 'No driver set'}
                                {group.guideLabel &&
                                    ` · Guide: ${group.guideLabel}`}
                            </span>
                            {group.outsourcedBy && (
                                <span className="font-medium text-foreground">
                                    Outsourced: {group.outsourcedBy}
                                </span>
                            )}
                            {group.run.clashesWith.length > 0 && (
                                <span className="inline-flex items-center gap-1 text-warning">
                                    <TriangleAlert
                                        aria-hidden
                                        className="size-3.5"
                                    />
                                    Overlaps another run of this van
                                </span>
                            )}
                            {group.run.jobClashes.length > 0 && (
                                <span className="inline-flex items-center gap-1 text-warning">
                                    <TriangleAlert
                                        aria-hidden
                                        className="size-3.5"
                                    />
                                    The van has a job during this run
                                </span>
                            )}
                        </p>
                    )}
                </div>
                {isRun ? (
                    <span className="flex shrink-0 items-center gap-1">
                        <StatusBadge
                            status={{
                                value: group.run.overSeats ? 'over' : 'seats',
                                label:
                                    group.run.seats === null
                                        ? `${group.run.pax} pax`
                                        : `${group.run.pax} / ${group.run.seats} seats`,
                                tone: group.run.overSeats
                                    ? 'warning'
                                    : 'neutral',
                            }}
                            dot={false}
                        />
                        {canManage && (
                            <RunMenu
                                title={title}
                                onChange={onChangeRun}
                                onRemove={onRemoveRun}
                            />
                        )}
                    </span>
                ) : (
                    <span className="shrink-0 text-sm text-muted-foreground">
                        {group.rows.length === 1
                            ? '1 transfer'
                            : `${group.rows.length} transfers`}{' '}
                        · {pax} pax
                    </span>
                )}
            </div>

            <div className="hidden md:block">
                <Table>
                    <TableHeader>
                        <TableRow>
                            {canManage && <TableHead className="w-8" />}
                            <TableHead>Room</TableHead>
                            <TableHead>Lead guest</TableHead>
                            <TableHead>Booking</TableHead>
                            {!isRun && <TableHead>Trip</TableHead>}
                            <TableHead>Pax</TableHead>
                            <TableHead>Flight</TableHead>
                            <TableHead className="text-right">Bags</TableHead>
                            <TableHead>Type</TableHead>
                            <TableHead>Note</TableHead>
                            <TableHead className="text-right">
                                {isRun ? tickHeading : ''}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {group.rows.map((row) => (
                            <TableRow key={row.id}>
                                {canManage && (
                                    <TableCell>
                                        <Checkbox
                                            aria-label={`Select ${guestName(row)}`}
                                            checked={selected.has(row.id)}
                                            onCheckedChange={(on) =>
                                                onSelect([row.id], on)
                                            }
                                        />
                                    </TableCell>
                                )}
                                <TableCell className="font-medium tabular-nums">
                                    {row.unit}
                                </TableCell>
                                <TableCell>{row.guest ?? '—'}</TableCell>
                                <TableCell>
                                    <BookingLink row={row} />
                                </TableCell>
                                {!isRun && (
                                    <TableCell>
                                        <div className="flex flex-col">
                                            <span>{row.directionLabel}</span>
                                            <span className="text-xs text-muted-foreground tabular-nums">
                                                {row.pickupTime}
                                            </span>
                                        </div>
                                    </TableCell>
                                )}
                                <TableCell>
                                    <PaxIcons row={row} />
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    {row.flightNumber ?? '—'}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {row.bags ?? '—'}
                                </TableCell>
                                <TableCell>{row.modeLabel}</TableCell>
                                <TableCell className="min-w-48">
                                    <PartLine row={row} />
                                    <TransferNoteField
                                        row={row}
                                        canEdit={canManage}
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    {end(row)}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <ul className="flex flex-col divide-y md:hidden">
                {group.rows.map((row) => (
                    <li
                        key={row.id}
                        className="flex items-center gap-3 px-3 py-2"
                    >
                        {canManage && (
                            <Checkbox
                                aria-label={`Select ${guestName(row)}`}
                                checked={selected.has(row.id)}
                                onCheckedChange={(on) => onSelect([row.id], on)}
                            />
                        )}
                        <div className="flex min-w-0 flex-1 flex-col">
                            <span className="flex min-w-0 items-center gap-2 text-sm font-medium">
                                <span className="truncate">
                                    {row.unit} · {guestName(row)}
                                </span>
                                <PaxIcons row={row} />
                            </span>
                            <span className="truncate text-xs text-muted-foreground">
                                {[
                                    isRun ? null : tripText(row),
                                    row.reference,
                                    row.flightNumber,
                                    row.modeLabel,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                            <PartLine row={row} />
                            <TransferNoteField
                                row={row}
                                canEdit={canManage}
                                className="mt-1 text-xs"
                            />
                        </div>
                        {end(row)}
                    </li>
                ))}
            </ul>
        </section>
    );
}

function BookingLink({ row }: { row: Row }) {
    return (
        <Link
            href={reservationTransfers.url({ reservation: row.reservationId })}
            className="tabular-nums underline-offset-4 hover:underline"
        >
            {row.reference}
        </Link>
    );
}

/** The run's ⋯ menu. Change van and driver and Change time open the same Dialog, filled with the run. */
function RunMenu({
    title,
    onChange,
    onRemove,
}: {
    title: string;
    onChange: () => void;
    onRemove: () => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                render={
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={`Actions for ${title}`}
                    />
                }
            >
                <Ellipsis />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-auto min-w-48">
                <DropdownMenuItem onClick={onChange}>
                    <Bus />
                    Change van and driver
                </DropdownMenuItem>
                <DropdownMenuItem onClick={onChange}>
                    <Clock />
                    Change time
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem variant="destructive" onClick={onRemove}>
                    <X />
                    Remove from van
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** Mark arrived or Mark left, or "✓ Arrived" with Undo, as the Boat Trips tick. Text only without `canTick`. */
function TickEnd({
    row,
    canTick,
    onTick,
}: {
    row: Row;
    canTick: boolean;
    onTick: (row: Row, ticked: boolean) => void;
}) {
    const word = transferTickWord(row.direction);
    const done = word === 'left' ? 'Left' : 'Arrived';

    if (row.ticked) {
        return (
            <span className="inline-flex items-center justify-end gap-2">
                <span className="inline-flex items-center gap-1 text-sm text-success">
                    <Check aria-hidden className="size-4" />
                    {done}
                </span>
                {canTick && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        aria-label={`Undo ${word} for ${guestName(row)}`}
                        onClick={() => onTick(row, false)}
                    >
                        <Undo2 data-icon="inline-start" />
                        Undo
                    </Button>
                )}
            </span>
        );
    }

    return canTick ? (
        <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => onTick(row, true)}
        >
            <Check data-icon="inline-start" />
            Mark {word}
        </Button>
    ) : (
        <span className="text-sm text-muted-foreground">—</span>
    );
}
