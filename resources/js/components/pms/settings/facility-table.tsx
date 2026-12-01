import { Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import { MoneyText } from '@/components/pms/money-text';
import {
    facilityKindCopy,
    facilityKindRoutes,
    type FacilityKind,
} from '@/components/pms/settings/facility-kind';
import { Badge } from '@/components/ui/badge';
import { Switch } from '@/components/ui/switch';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Facility = App.Data.Facilities.FacilityData;

/** How many start times the Sessions column lists before the rest fold into a "+X" badge. */
const SHOWN_SESSION_TIMES = 3;

/**
 * The start times of an activity's sessions as outline badges, or "Any time" with none. Past three, the rest fold into
 * one "+X" badge whose tooltip lists them, like the room type pills on Rate plans.
 */
function SessionTimes({ times }: { times: string[] }) {
    if (times.length === 0) {
        return <span className="text-muted-foreground">Any time</span>;
    }

    const shown = times.slice(0, SHOWN_SESSION_TIMES);
    const hidden = times.slice(SHOWN_SESSION_TIMES);

    return (
        <div className="flex items-center gap-1">
            {shown.map((time) => (
                <Badge key={time} variant="outline" className="tabular-nums">
                    {time}
                </Badge>
            ))}
            {hidden.length > 0 && (
                <Tooltip>
                    <TooltipTrigger
                        render={
                            <Badge
                                variant="secondary"
                                className="tabular-nums"
                                render={<button type="button" />}
                            />
                        }
                        aria-label={`${hidden.length} more sessions: ${hidden.join(', ')}`}
                    >
                        +{hidden.length}
                    </TooltipTrigger>
                    <TooltipContent className="max-w-64 tabular-nums">
                        {hidden.join(', ')}
                    </TooltipContent>
                </Tooltip>
            )}
        </div>
    );
}
/**
 * The Activities or Facilities settings list in its saved order. Each row has Move up, Move down and Edit, like Charge
 * items. Rows that are off stay in place and are muted. Activities add a Sessions column with the start times. With no
 * rows the table keeps its header and shows the empty state in one row.
 */
export function FacilityTable({
    kind,
    facilities,
    currency,
    busyIds,
    onMove,
    onToggleActive,
}: {
    kind: FacilityKind;
    facilities: Facility[];
    currency: App.Data.Property.CurrencyData | null;
    busyIds: Set<number>;
    onMove: (from: number, to: number) => void;
    onToggleActive: (facility: Facility, active: boolean) => void;
}) {
    const activeFacilities = facilities.filter((facility) => facility.active);
    const copy = facilityKindCopy[kind];
    const { show } = facilityKindRoutes(kind);
    const showSessions = kind === 'activity';

    return (
        <div className="overflow-auto rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-28">Available</TableHead>
                        <TableHead>Name</TableHead>
                        <TableHead>Booked by</TableHead>
                        <TableHead className="text-right">How many</TableHead>
                        <TableHead className="text-right">
                            Rate{currency ? ` (${currency.code})` : ''}
                        </TableHead>
                        {showSessions && <TableHead>Sessions</TableHead>}
                        <TableHead>
                            <span className="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {facilities.length === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell colSpan={showSessions ? 7 : 6}>
                                <EmptyState
                                    icon={copy.icon}
                                    title={copy.emptyTitle}
                                    description={copy.emptyDescription}
                                />
                            </TableCell>
                        </TableRow>
                    )}
                    {facilities.map((facility) => {
                        const position = activeFacilities.indexOf(facility);

                        return (
                            <TableRow
                                key={facility.id}
                                className={
                                    facility.active
                                        ? undefined
                                        : 'text-muted-foreground'
                                }
                            >
                                <TableCell>
                                    <Switch
                                        size="sm"
                                        checked={facility.active}
                                        disabled={busyIds.has(facility.id)}
                                        aria-label={`Make ${facility.name} ${facility.active ? 'unavailable' : 'available'}`}
                                        onCheckedChange={(active) =>
                                            onToggleActive(facility, active)
                                        }
                                    />
                                </TableCell>
                                <TableCell className="font-medium">
                                    <Link
                                        href={show.url({
                                            facility: facility.id,
                                        })}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {facility.name}
                                    </Link>
                                </TableCell>
                                <TableCell>{facility.bookedByLabel}</TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {facility.capacity} {facility.unitLabel}
                                </TableCell>
                                <TableCell className="text-right">
                                    {facility.amount === null ? (
                                        <span className="text-muted-foreground">
                                            Charge by hand
                                        </span>
                                    ) : (
                                        <>
                                            <MoneyText
                                                amount={facility.amount}
                                                currency={currency}
                                                plain
                                            />{' '}
                                            <span className="text-muted-foreground">
                                                {facility.rateBasisLabel.toLowerCase()}
                                            </span>
                                        </>
                                    )}
                                </TableCell>
                                {showSessions && (
                                    <TableCell className="tabular-nums">
                                        <SessionTimes
                                            times={facility.sessionTimes}
                                        />
                                    </TableCell>
                                )}
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        {facility.active && (
                                            <>
                                                <Button
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    aria-label={`Move ${facility.name} up`}
                                                    disabled={
                                                        position === 0 ||
                                                        busyIds.has(facility.id)
                                                    }
                                                    onClick={() =>
                                                        onMove(
                                                            position,
                                                            position - 1,
                                                        )
                                                    }
                                                >
                                                    <ArrowUp />
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    aria-label={`Move ${facility.name} down`}
                                                    disabled={
                                                        position ===
                                                            activeFacilities.length -
                                                                1 ||
                                                        busyIds.has(facility.id)
                                                    }
                                                    onClick={() =>
                                                        onMove(
                                                            position,
                                                            position + 1,
                                                        )
                                                    }
                                                >
                                                    <ArrowDown />
                                                </Button>
                                            </>
                                        )}
                                        <Link
                                            href={show.url({
                                                facility: facility.id,
                                            })}
                                            className={buttonVariants({
                                                variant: 'ghost',
                                                size: 'sm',
                                            })}
                                        >
                                            Edit
                                        </Link>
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
