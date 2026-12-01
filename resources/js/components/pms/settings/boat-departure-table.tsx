import { Link } from '@inertiajs/react';
import { Ellipsis, ExternalLink, Info, Ship } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Popover,
    PopoverContent,
    PopoverDescription,
    PopoverHeader,
    PopoverTitle,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { mealPeriods as mealPeriodsRoute } from '@/routes/settings';
import { schedule } from '@/routes/settings/transportation/routes';

type Departure = App.Data.Boats.BoatDepartureData;
type Fare = App.Data.Boats.BoatFareData;
type MealPeriod = App.Data.Meals.MealPeriodData;
type Route = App.Data.Transportation.TransportRouteData;

/**
 * The Meals header with an info button. The popover lists the active meal times and the rule, and links to the meal
 * periods, where a wrong result is fixed. A popover, not a hover card, so it also opens on a tap.
 */
function MealsHeader({ mealPeriods }: { mealPeriods: MealPeriod[] }) {
    return (
        <div className="flex items-center gap-1">
            Meals
            <Popover>
                <PopoverTrigger
                    render={
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-xs"
                            aria-label="Meal times"
                        />
                    }
                >
                    <Info />
                </PopoverTrigger>
                <PopoverContent className="w-72" align="end">
                    <PopoverHeader>
                        <PopoverTitle>Meal times</PopoverTitle>
                    </PopoverHeader>
                    {mealPeriods.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No meal periods yet.
                        </p>
                    ) : (
                        <dl className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 text-sm">
                            {mealPeriods.map((mealPeriod) => (
                                <div key={mealPeriod.id} className="contents">
                                    <dt>{mealPeriod.name}</dt>
                                    <dd className="tabular-nums">
                                        {mealPeriod.startsAt}–
                                        {mealPeriod.endsAt}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    )}
                    <PopoverDescription>
                        Boat in: meals that end after the boat arrives. Boat
                        out: meals that start before the boat leaves.
                    </PopoverDescription>
                    {/* A new tab keeps the departures open while staff fix the times. Inertia's Link cannot open one. */}
                    <a
                        href={mealPeriodsRoute.url()}
                        target="_blank"
                        rel="noopener noreferrer"
                        className={buttonVariants({
                            variant: 'link',
                            size: 'sm',
                            className: 'h-auto self-start p-0',
                        })}
                    >
                        Edit meal periods
                        <ExternalLink data-icon="inline-end" />
                        <span className="sr-only">(opens in a new tab)</span>
                    </a>
                </PopoverContent>
            </Popover>
        </div>
    );
}

/** The fare's name, with its adult price when it has one. Shared with the departure form. */
export function fareLabel(fare: Fare, money: Intl.NumberFormat): string {
    const name = !fare.isFare
        ? `${fare.name} (Not a fare)`
        : fare.active
          ? fare.name
          : `${fare.name} (unavailable)`;

    return fare.amount === null
        ? name
        : `${name} · ${money.format(Number(fare.amount))}`;
}

/**
 * One boat direction's departures, sorted by the server: one route's on its Schedule, every route's on Boat schedules (with
 * `showRoute`). Unavailable rows stay in place and are muted. The Pick-up point column shows only when a departure boards
 * somewhere other than its route's place. With no departures, the header stays and an empty state fills the body.
 */
export function BoatDepartureTable({
    departures,
    directionLabel,
    emptyTitle,
    emptyDescription,
    routes,
    showRoute = false,
    mealPeriods,
    money,
    togglingIds,
    onToggleActive,
    onEdit,
    onDelete,
}: {
    departures: Departure[];
    /** "Boat in" or "Boat out", named in the empty state. */
    directionLabel: string;
    /** Replaces "No boat in departures yet.", for example when a search hides every row. */
    emptyTitle?: string;
    emptyDescription: string;
    /** The departures' routes: a pick-up point that names the route's place is not shown. */
    routes: Route[];
    /** Adds the Route column, linking to the route's Schedule. */
    showRoute?: boolean;
    mealPeriods: MealPeriod[];
    money: Intl.NumberFormat;
    togglingIds: Set<number>;
    onToggleActive: (departure: Departure, active: boolean) => void;
    onEdit: (departure: Departure) => void;
    onDelete: (departure: Departure) => void;
}) {
    const routePlace = (departure: Departure) =>
        routes.find((route) => route.id === departure.routeId)?.place ?? '';
    const ownPickup = (departure: Departure) =>
        departure.pickupPoint !== null &&
        departure.pickupPoint.trim().toLowerCase() !==
            routePlace(departure).trim().toLowerCase()
            ? departure.pickupPoint
            : null;
    const showPickup = departures.some(
        (departure) => ownPickup(departure) !== null,
    );
    // The Route column adds 224px (w-56) and the Pick-up point column 192px (w-48).
    const minWidth = showRoute
        ? showPickup
            ? 'min-w-[1564px]'
            : 'min-w-[1374px]'
        : showPickup
          ? 'min-w-[1340px]'
          : 'min-w-[1150px]';

    return (
        <div className="overflow-auto rounded-lg border">
            <Table className={`${minWidth} table-fixed`}>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-28">Available</TableHead>
                        {showRoute && (
                            <TableHead className="w-56">Route</TableHead>
                        )}
                        <TableHead className="w-24">Leaves</TableHead>
                        <TableHead className="w-24">Arrives</TableHead>
                        {showPickup && (
                            <TableHead className="w-48">
                                Pick-up point
                            </TableHead>
                        )}
                        <TableHead className="w-20 text-right">Seats</TableHead>
                        <TableHead className="w-48">
                            Default boat & crew
                        </TableHead>
                        <TableHead className="w-64">Fare</TableHead>
                        <TableHead className="w-64">
                            <MealsHeader mealPeriods={mealPeriods} />
                        </TableHead>
                        <TableHead className="w-14">
                            <span className="sr-only">Actions</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {departures.length === 0 && (
                        <TableRow className="hover:bg-transparent">
                            <TableCell
                                colSpan={
                                    8 +
                                    (showPickup ? 1 : 0) +
                                    (showRoute ? 1 : 0)
                                }
                            >
                                <EmptyState
                                    icon={Ship}
                                    title={
                                        emptyTitle ??
                                        `No ${directionLabel.toLowerCase()} departures yet.`
                                    }
                                    description={emptyDescription}
                                />
                            </TableCell>
                        </TableRow>
                    )}
                    {departures.map((departure) => (
                        <TableRow
                            key={departure.id}
                            className={
                                departure.active
                                    ? undefined
                                    : 'text-muted-foreground'
                            }
                        >
                            <TableCell>
                                <Switch
                                    size="sm"
                                    checked={departure.active}
                                    disabled={togglingIds.has(departure.id)}
                                    aria-label={`Make ${departure.leavesAt} ${departure.direction === 'in' ? 'boat in' : 'boat out'} ${departure.active ? 'unavailable' : 'available'}`}
                                    onCheckedChange={(active) =>
                                        onToggleActive(departure, active)
                                    }
                                />
                            </TableCell>
                            {showRoute && (
                                <TableCell className="font-medium">
                                    <Link
                                        href={schedule.url({
                                            transportRoute: departure.routeId,
                                        })}
                                        className="hover:underline"
                                    >
                                        {departure.routeName}
                                    </Link>
                                </TableCell>
                            )}
                            <TableCell className="tabular-nums">
                                {departure.leavesAt}
                            </TableCell>
                            <TableCell className="tabular-nums">
                                {departure.arrivesAt}
                            </TableCell>
                            {showPickup && (
                                <TableCell>
                                    {ownPickup(departure) ?? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    )}
                                </TableCell>
                            )}
                            <TableCell className="text-right tabular-nums">
                                {departure.seats ?? (
                                    <span className="text-muted-foreground">
                                        —
                                    </span>
                                )}
                            </TableCell>
                            <TableCell className="whitespace-normal">
                                {(() => {
                                    // The boat on one line, then "Awang (in charge), Daus": the one in charge first,
                                    // then the assistants. The cell wraps so a long crew stays inside its column.
                                    const [first, ...others] =
                                        departure.crewNames;
                                    const crewText = [
                                        first !== undefined &&
                                        departure.inChargeId !== null
                                            ? `${first} (in charge)`
                                            : first,
                                        ...others,
                                    ]
                                        .filter(Boolean)
                                        .join(', ');

                                    return departure.defaultBoatName === null &&
                                        crewText === '' ? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    ) : (
                                        <div className="flex flex-col">
                                            {departure.defaultBoatName && (
                                                <span>
                                                    {departure.defaultBoatName}
                                                </span>
                                            )}
                                            {crewText !== '' && (
                                                <span className="text-xs text-muted-foreground">
                                                    {crewText}
                                                </span>
                                            )}
                                        </div>
                                    );
                                })()}
                            </TableCell>
                            <TableCell>
                                {departure.fare === null ? (
                                    <span className="text-muted-foreground">
                                        No fare
                                    </span>
                                ) : (
                                    fareLabel(departure.fare, money)
                                )}
                            </TableCell>
                            <TableCell className="whitespace-normal">
                                {departure.meals.length === 0 ? (
                                    <span className="text-muted-foreground">
                                        —
                                    </span>
                                ) : (
                                    <div className="flex flex-wrap gap-1">
                                        {departure.meals.map((meal) => (
                                            <Badge key={meal} variant="outline">
                                                {meal}
                                            </Badge>
                                        ))}
                                    </div>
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
                                                    aria-label={`Actions for ${departure.leavesAt}`}
                                                />
                                            }
                                        >
                                            <Ellipsis />
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    onEdit(departure)
                                                }
                                            >
                                                Edit
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    onDelete(departure)
                                                }
                                            >
                                                Delete
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}
