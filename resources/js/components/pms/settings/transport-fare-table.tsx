import { Link } from '@inertiajs/react';
import { Ellipsis, Ticket } from 'lucide-react';
import { taxLabel } from '@/components/pms/charge-item-taxes-field';
import { EmptyState } from '@/components/pms/empty-state';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { edit as editChargeItem } from '@/routes/settings/charge-items';

type Fare = App.Data.Transportation.TransportFareRowData;
type Option = { value: string; label: string };

const plural = (count: number, word: string) =>
    `${count} ${word}${count === 1 ? '' : 's'}`;

/** "2 departures, 1 route", or null when nothing available uses the fare. */
function usedByText(fare: Fare): string | null {
    const parts = [
        fare.usedByRoutes > 0 ? plural(fare.usedByRoutes, 'route') : null,
        fare.usedByDepartures > 0
            ? plural(fare.usedByDepartures, 'departure')
            : null,
    ].filter((part) => part !== null);

    return parts.length === 0 ? null : parts.join(', ');
}

/**
 * The Fares tab's list. Unavailable fares stay in place and are muted. A fare that an available route or departure
 * uses cannot be turned off, so its switch is disabled with the reason. With no fares the table keeps its header and shows the
 * empty state in one row.
 */
export function TransportFareTable({
    fares,
    money,
    currency,
    units,
    togglingIds,
    onToggleActive,
    onEdit,
}: {
    fares: Fare[];
    money: Intl.NumberFormat;
    currency: App.Data.Property.CurrencyData;
    units: Option[];
    togglingIds: Set<number>;
    onToggleActive: (fare: Fare, active: boolean) => void;
    onEdit: (fare: Fare) => void;
}) {
    return (
        <div className="overflow-auto rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Available</TableHead>
                        <TableHead>Name</TableHead>
                        <TableHead className="text-right">Price</TableHead>
                        <TableHead>Children</TableHead>
                        <TableHead>Taxes</TableHead>
                        <TableHead>Used by</TableHead>
                        <TableHead>
                            <span className="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {fares.length === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={7}>
                                <EmptyState
                                    icon={Ticket}
                                    title="No fares yet."
                                    description="A fare is the one-way price of a trip, per guest or once per trip."
                                />
                            </TableCell>
                        </TableRow>
                    )}
                    {fares.map((fare) => {
                        const usedBy = usedByText(fare);
                        const inUse = fare.active && usedBy !== null;
                        const unit = units.find(
                            (option) => option.value === fare.chargingUnit,
                        );
                        const toggle = (
                            <Switch
                                size="sm"
                                checked={fare.active}
                                disabled={togglingIds.has(fare.id) || inUse}
                                aria-label={`Make ${fare.name} ${fare.active ? 'unavailable' : 'available'}`}
                                onCheckedChange={(active) =>
                                    onToggleActive(fare, active)
                                }
                            />
                        );

                        return (
                            <TableRow
                                key={fare.id}
                                className={
                                    fare.active
                                        ? undefined
                                        : 'text-muted-foreground'
                                }
                            >
                                <TableCell>
                                    {inUse ? (
                                        <Tooltip>
                                            <TooltipTrigger
                                                render={
                                                    <span className="inline-flex" />
                                                }
                                            >
                                                {toggle}
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                {`Used by ${usedBy} that ${fare.usedByRoutes + fare.usedByDepartures === 1 ? 'is' : 'are'} available. Change their fare first.`}
                                            </TooltipContent>
                                        </Tooltip>
                                    ) : (
                                        toggle
                                    )}
                                </TableCell>
                                <TableCell>
                                    <span className="font-medium">
                                        {fare.name}
                                    </span>
                                    {unit && (
                                        <span className="block text-xs text-muted-foreground">
                                            {unit.label}
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {fare.amount === null
                                        ? '—'
                                        : money.format(Number(fare.amount))}
                                </TableCell>
                                <TableCell>{fare.childrenSummary}</TableCell>
                                <TableCell>
                                    {fare.taxes.length === 0
                                        ? 'None'
                                        : fare.taxes
                                              .map((tax) =>
                                                  taxLabel(tax, currency),
                                              )
                                              .join(', ')}
                                </TableCell>
                                <TableCell>
                                    {usedBy ?? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger
                                                render={
                                                    <Button
                                                        variant="ghost"
                                                        size="icon-sm"
                                                        aria-label={`Actions for ${fare.name}`}
                                                    />
                                                }
                                            >
                                                <Ellipsis />
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    onClick={() => onEdit(fare)}
                                                >
                                                    Edit
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    render={
                                                        <Link
                                                            href={editChargeItem(
                                                                {
                                                                    chargeItem:
                                                                        fare.id,
                                                                },
                                                            )}
                                                        />
                                                    }
                                                >
                                                    More settings
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                </TableCell>
                            </TableRow>
                        );
                    })}
                </TableBody>
            </Table>
        </div>
    );
}
