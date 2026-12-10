import { Bus, Pencil, Plus, Ship, TriangleAlert } from 'lucide-react';
import { Fragment, useState } from 'react';
import { formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { ChangeBoatTripDialog } from '@/components/pms/reservations/change-boat-trip-dialog';
import type { TransportDeparture } from '@/components/pms/reservations/boat-trips';
import { RoadLegDialog } from '@/components/pms/reservations/road-leg-dialog';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Row = App.Data.Transportation.TransportLegRowData;
type Route = App.Data.Transfers.TransferRouteData;
type SetupUnit = App.Data.Boats.BoatSetupUnitData;

type Editing = { open: boolean; row: Row | null };

/** The rows of one room, in travel order (the server sends them that way). */
function byRoom(rows: Row[]): { unitId: number; label: string; rows: Row[] }[] {
    const rooms: { unitId: number; label: string; rows: Row[] }[] = [];

    for (const row of rows) {
        const room = rooms.find((candidate) => candidate.unitId === row.unitId);

        if (room === undefined) {
            rooms.push({
                unitId: row.unitId,
                label: row.unitLabel,
                rows: [row],
            });
        } else {
            room.rows.push(row);
        }
    }

    return rooms;
}

/** A blank row for the part after `row`, for the transfer Dialog to add. */
function nextPart(row: Row): Row {
    return {
        ...row,
        part: row.part + 1,
        partCount: row.partCount + 1,
        chargeType: null,
        chargeTypeLabel: null,
        routeId: null,
        routeName: null,
        time: null,
        flightNumber: null,
        bags: null,
        note: null,
        handoverNote: null,
        run: null,
        price: null,
        canAddPart: false,
    };
}

/** "Sandakan Airport to Resort" for a van, "Terminal Feri Menumbok · 09:00 → 09:45" for a scheduled boat. */
function routeText(row: Row): string {
    return (
        [row.routeName, row.departureLabel].filter(Boolean).join(' · ') || '—'
    );
}

/**
 * The reservation page Transport tab: every leg of every room in travel order, in by road then boat and out by boat
 * then road, for the modes the property uses. A leg's edit button opens the boat Dialog or the transfer Dialog; a leg
 * not set shows "Not set". A transfer in parts has a row per part ("Part 1 of 2", with its handover note), and its last
 * part has "Add next part". See docs/24-transportation/06-legs.md#transport-tab and
 * docs/24-transportation/11-multi-leg-transfers.md.
 */
export function TransportTab({
    reservationId,
    rows,
    newTransferChargeType,
    routes,
    chargeTypes,
    boatSetup,
    departures,
    currency,
}: {
    reservationId: number;
    rows: Row[];
    /** The type a new transfer starts with: In package on a partner lodge's stay of a package. */
    newTransferChargeType: App.Enums.TransportChargeType | null;
    routes: Route[];
    chargeTypes: Partial<Record<App.Enums.TransportMode, EnumOption[]>>;
    boatSetup: SetupUnit[];
    /** The available boat departures, or undefined until the boat Dialog loads them. */
    departures: TransportDeparture[] | undefined;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const [editing, setEditing] = useState<Editing>({ open: false, row: null });

    if (rows.length === 0) {
        return (
            <EmptyState
                icon={Bus}
                title="No rooms to set transport for."
                description="Cancelled and no-show rooms keep only the legs they had."
            />
        );
    }

    const roadRoutes = routes.filter((route) => route.mode === 'road');
    const boatRoutes = routes.filter((route) => route.mode === 'boat');
    const row = editing.row;
    const setupUnit =
        row === null
            ? undefined
            : boatSetup.find((unit) => unit.id === row.unitId);

    return (
        <>
            <div className="overflow-auto rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Leg</TableHead>
                            <TableHead>Type</TableHead>
                            <TableHead>Route</TableHead>
                            <TableHead>Time</TableHead>
                            <TableHead>Flight · Bags</TableHead>
                            <TableHead>Boat or van</TableHead>
                            <TableHead>Fare</TableHead>
                            <TableHead className="w-12">
                                <span className="sr-only">Edit</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {byRoom(rows).map((room) => (
                            <Fragment key={room.unitId}>
                                <TableRow className="bg-muted/50 hover:bg-muted/50">
                                    <TableCell
                                        colSpan={8}
                                        className="font-medium"
                                    >
                                        {room.label}
                                    </TableCell>
                                </TableRow>
                                {room.rows.map((leg) => {
                                    const Icon =
                                        leg.mode === 'boat' ? Ship : Bus;
                                    const set = leg.chargeType !== null;

                                    return (
                                        <TableRow
                                            key={`${leg.mode}-${leg.direction}-${leg.part}`}
                                        >
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    <Icon className="size-4 text-muted-foreground" />
                                                    <div className="flex flex-col">
                                                        <span>
                                                            {leg.directionLabel}
                                                        </span>
                                                        {leg.partCount > 1 && (
                                                            <span className="text-xs text-muted-foreground">
                                                                Part {leg.part}{' '}
                                                                of{' '}
                                                                {leg.partCount}
                                                            </span>
                                                        )}
                                                        <span className="text-xs text-muted-foreground tabular-nums">
                                                            {formatDate(
                                                                leg.date,
                                                            )}
                                                        </span>
                                                    </div>
                                                </div>
                                            </TableCell>
                                            <TableCell
                                                className={
                                                    set
                                                        ? undefined
                                                        : 'text-muted-foreground'
                                                }
                                            >
                                                {leg.chargeTypeLabel ??
                                                    'Not set'}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-col">
                                                    <span>
                                                        {set
                                                            ? routeText(leg)
                                                            : '—'}
                                                    </span>
                                                    {leg.needsRoute && (
                                                        <span className="flex items-center gap-1 text-xs text-warning-text">
                                                            <TriangleAlert className="size-3" />
                                                            Pick a route
                                                        </span>
                                                    )}
                                                    {!leg.departureAvailable && (
                                                        <span className="text-xs text-warning-text">
                                                            Departure
                                                            unavailable
                                                        </span>
                                                    )}
                                                    {leg.handoverNote && (
                                                        <span className="text-xs text-muted-foreground">
                                                            Handover:{' '}
                                                            {leg.handoverNote}
                                                        </span>
                                                    )}
                                                    {leg.note && (
                                                        <span className="text-xs text-muted-foreground">
                                                            {leg.note}
                                                        </span>
                                                    )}
                                                    {leg.canAddPart && (
                                                        <Button
                                                            variant="link"
                                                            size="sm"
                                                            className="h-auto self-start p-0"
                                                            onClick={() =>
                                                                setEditing({
                                                                    open: true,
                                                                    row: nextPart(
                                                                        leg,
                                                                    ),
                                                                })
                                                            }
                                                        >
                                                            <Plus />
                                                            Add next part
                                                        </Button>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="tabular-nums">
                                                {leg.time ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {[
                                                    leg.flightNumber,
                                                    leg.bags === null
                                                        ? null
                                                        : `${leg.bags} ${leg.bags === 1 ? 'bag' : 'bags'}`,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ') || '—'}
                                            </TableCell>
                                            <TableCell>
                                                {(set && leg.run) || '—'}
                                            </TableCell>
                                            <TableCell className="tabular-nums">
                                                {leg.price ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {leg.canEdit && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Change ${leg.directionLabel.toLowerCase()}${leg.partCount > 1 ? ` part ${leg.part}` : ''} of ${leg.unitLabel}`}
                                                        onClick={() =>
                                                            setEditing({
                                                                open: true,
                                                                row: leg,
                                                            })
                                                        }
                                                    >
                                                        <Pencil />
                                                    </Button>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </Fragment>
                        ))}
                    </TableBody>
                </Table>
            </div>
            {row !== null && row.mode === 'road' && (
                <RoadLegDialog
                    open={editing.open}
                    onOpenChange={(open) =>
                        setEditing((current) => ({ ...current, open }))
                    }
                    reservationId={reservationId}
                    row={row}
                    newChargeType={newTransferChargeType}
                    routes={roadRoutes}
                    chargeTypes={chargeTypes.road ?? []}
                    currency={currency}
                />
            )}
            {row !== null && row.mode === 'boat' && setupUnit !== undefined && (
                <ChangeBoatTripDialog
                    open={editing.open}
                    onOpenChange={(open) =>
                        setEditing((current) => ({ ...current, open }))
                    }
                    reservationId={reservationId}
                    unit={{
                        id: setupUnit.id,
                        roomType: setupUnit.label,
                        primaryGuest: null,
                        boatIn: setupUnit.boatIn,
                        boatOut: setupUnit.boatOut,
                        arrival: setupUnit.arrival,
                        departure: setupUnit.departure,
                        arrivalTime: setupUnit.arrivalTime,
                        departureTime: setupUnit.departureTime,
                    }}
                    direction={row.direction}
                    departures={departures}
                    routes={boatRoutes}
                />
            )}
        </>
    );
}
