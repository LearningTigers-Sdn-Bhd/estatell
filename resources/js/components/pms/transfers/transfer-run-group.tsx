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
import type { ReactNode } from 'react';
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
import { partLabel, runParts, transferTickWord } from '@/lib/transfer-runs';
import type { TransferRun } from '@/lib/transfer-runs';
import { cn } from '@/lib/utils';
import { transfers as reservationTransfers } from '@/routes/reservations';
import { TransferNoteField } from './transfer-note-field';

type Row = App.Data.Transfers.TransferRunRowData;

/** One group of the List tab: a stored van run, or the transfers with no van yet. */
export type TransferGroup =
    | {
          kind: 'run';
          key: string;
          rows: Row[];
          run: TransferRun<Row>;
          /** Null when an outside driver brings their own vehicle. */
          vehicleLabel: string | null;
          driverLabel: string | null;
          /** The driver without the subcontractor, which the header names on its own. */
          driverName: string | null;
          guideLabel: string | null;
          /** The subcontractor the driver works for: "Outsourced: Kina Tours". */
          outsourcedBy: string | null;
          /** "Van 1 (Ali) collects at 12:30": the run of the guests' next part. */
          next: string | null;
      }
    | { kind: 'no_van'; key: string; rows: Row[] };

/**
 * "Part 2 of 2 · Meet: Mile 32 Shell station" on a row whose run header does not say it for every row. See docs/24-transportation/11-multi-leg-transfers.md.
 */
function PartLine({
    row,
    header,
}: {
    row: Row;
    header: ReturnType<typeof runParts>;
}) {
    const text = [
        header.part === null ? partLabel(row) : null,
        header.handover === null && row.handoverNote
            ? `Meet: ${row.handoverNote}`
            : null,
    ].filter(Boolean);

    return text.length === 0 ? null : (
        <span className="block text-xs text-muted-foreground">
            {text.join(' · ')}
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
                className={cn(
                    'flex items-center gap-1',
                    row.children === 0 && 'text-muted-foreground',
                )}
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

/** "10:00 → 12:00", or "10:00" when the route has no travel time. */
function runTimes(run: TransferRun<Row>): string {
    return run.endsAt === null
        ? run.pickupTime
        : `${run.pickupTime} → ${run.endsAt}`;
}

/** One fact of a run header: a muted label, then its value. */
function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <span>
            <span className="text-muted-foreground">{label}</span> {children}
        </span>
    );
}

function guestName(row: Row): string {
    return row.guest ?? row.reference;
}

/**
 * One group of the Transfers List tab, built like a Boat Trips sailing: a header line (times and route in focus, then
 * direction and part), a line of facts (driver, van, Meet, Next) and warnings, the seats badge and the run's ⋯ menu, then one row per room with its note and Arrived or Left tick.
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
    const header = isRun
        ? runParts(group.rows)
        : { part: null, handover: null };
    const words = [...new Set(group.rows.map(transferTickWord))];
    const tickHeading = words.length === 1 ? doneWord(words[0]) : 'Arrived';
    const title = isRun
        ? `${group.rows[0].directionLabel} · ${runTimes(group.run)}`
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
            <div className="flex items-start gap-3 bg-muted/50 px-3 py-1.5">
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
                <div className="flex min-w-0 flex-1 flex-col">
                    <div className="flex flex-wrap items-baseline gap-x-3">
                        <h2 className="flex flex-wrap items-baseline gap-x-3 text-sm">
                            {isRun ? (
                                <>
                                    <span className="font-semibold tabular-nums">
                                        {runTimes(group.run)}
                                    </span>
                                    <span className="font-medium">
                                        {group.run.routeName}
                                    </span>
                                </>
                            ) : (
                                <span className="flex items-center gap-2 font-semibold">
                                    {canManage && (
                                        <TriangleAlert
                                            aria-hidden
                                            className="size-4 text-warning"
                                        />
                                    )}
                                    {title}
                                </span>
                            )}
                        </h2>
                        {isRun && (
                            <span className="text-sm text-muted-foreground">
                                {[group.rows[0].directionLabel, header.part]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                        )}
                    </div>
                    {isRun && (
                        <p className="flex flex-wrap items-center gap-x-4 text-sm">
                            {group.outsourcedBy && (
                                <Fact label="Outsourced">
                                    {group.outsourcedBy}
                                </Fact>
                            )}
                            {group.vehicleLabel !== null && (
                                <Fact label="Van">{group.vehicleLabel}</Fact>
                            )}
                            <Fact label="Driver">
                                {group.driverName ?? 'Not set'}
                            </Fact>
                            {group.guideLabel && (
                                <Fact label="Guide">{group.guideLabel}</Fact>
                            )}
                            {header.handover && (
                                <Fact label="Meet">{header.handover}</Fact>
                            )}
                            {group.next && (
                                <Fact label="Next">{group.next}</Fact>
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
                                hasVan={group.vehicleLabel !== null}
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
                <Table className="xl:table-fixed">
                    <TableHeader>
                        <TableRow className="[&>th]:h-8 [&>th]:text-xs [&>th]:text-muted-foreground">
                            {canManage && <TableHead className="w-8" />}
                            <TableHead className="w-24">Room</TableHead>
                            <TableHead className="w-44">Lead guest</TableHead>
                            <TableHead className="w-36">Booking</TableHead>
                            {!isRun && (
                                <TableHead className="w-28">Trip</TableHead>
                            )}
                            <TableHead className="w-24">Pax</TableHead>
                            <TableHead className="w-24">Flight</TableHead>
                            <TableHead className="w-16 text-right">
                                Bags
                            </TableHead>
                            <TableHead className="w-32">Type</TableHead>
                            <TableHead>Note</TableHead>
                            <TableHead className="w-48 text-right">
                                {isRun ? tickHeading : ''}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {group.rows.map((row) => (
                            <TableRow
                                key={row.id}
                                className="[&>td]:truncate [&>td]:py-1"
                            >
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
                                <TableCell className="font-medium">
                                    {row.guest ?? '—'}
                                </TableCell>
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
                                <TableCell className="text-muted-foreground tabular-nums">
                                    {row.flightNumber ?? '—'}
                                </TableCell>
                                <TableCell className="text-right text-muted-foreground tabular-nums">
                                    {row.bags ?? '—'}
                                </TableCell>
                                <TableCell className="text-muted-foreground">
                                    {row.modeLabel}
                                </TableCell>
                                <TableCell className="min-w-48">
                                    <PartLine row={row} header={header} />
                                    <TransferNoteField
                                        row={row}
                                        canEdit={canManage}
                                        className="h-7"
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
                            <PartLine row={row} header={header} />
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
            className="text-muted-foreground tabular-nums underline-offset-4 hover:text-foreground hover:underline"
        >
            {row.reference}
        </Link>
    );
}

/** The run's ⋯ menu. Change van and driver and Change time open the same Dialog, filled with the run. */
function RunMenu({
    title,
    hasVan,
    onChange,
    onRemove,
}: {
    title: string;
    /** False on an outside driver's own vehicle: there is no van to remove from. */
    hasVan: boolean;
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
                        size="icon-sm"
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
                    {hasVan ? 'Remove from van' : 'Remove driver'}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** "Arrived", "Left" or "Handed over": the tick's word as a heading. */
function doneWord(word: string): string {
    return word.charAt(0).toUpperCase() + word.slice(1);
}

/** Mark arrived, Mark handed over or Mark left, or "✓ Arrived" with Undo, as the Boat Trips tick. Text only without `canTick`. */
function TickEnd({
    row,
    canTick,
    onTick,
}: {
    row: Row;
    canTick: boolean;
    onTick: (row: Row, ticked: boolean) => void;
}) {
    const word = transferTickWord(row);
    const done = doneWord(word);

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
