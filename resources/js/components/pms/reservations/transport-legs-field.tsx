import { Bus, Ship } from 'lucide-react';
import { EnumSelect } from '@/components/pms/enum-select';
import {
    boatOptions,
    choiceOf,
    isTimed,
    overSeatsMessage,
    type TransportDeparture,
} from '@/components/pms/reservations/boat-trips';
import {
    legError,
    FORM_ORDER,
    type BoatLegChoice,
    type LegChoices,
    type LegDirection,
} from '@/components/pms/reservations/transport-legs';
import {
    defaultPickupTime,
    NO_TRANSFER,
    routeOf,
    transferOptions,
    type TransferChoice,
} from '@/components/pms/transfer-picks';
import { transferPrice } from '@/components/pms/transfer-price';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { formatBusinessDay } from '@/lib/business-date';

type Route = App.Data.Transfers.TransferRouteData;

/** The seats of one direction's departures on its date, from the server. */
export type LegSeats = {
    seats: Record<string, number>;
    cancelled: number[];
    loaded: boolean;
};

type Props = {
    id: string;
    legs: LegChoices;
    onChange: (legs: LegChoices) => void;
    /** Whether the property uses boats: the boat rows show (a departure, Charter or Own boat). */
    hasBoats: boolean;
    /** The available boat departures, both directions. */
    departures: TransportDeparture[];
    /** The active routes of every mode the property uses. Road routes show the transfer rows; boat routes are a charter's. */
    routes: Route[];
    currency: App.Data.Property.CurrencyData | null;
    /**
     * The arrival (in) and departure (out) times of the Stay row. Null on the portal, which has none: a charter or own
     * boat then asks for its Boat time, and Pick-up starts empty.
     */
    stayTimes: Record<LegDirection, string> | null;
    /** The arrival (in) and departure (out) dates, shown beside each heading. Left out on the portal. */
    stayDates?: Record<LegDirection, string>;
    /** The seats taken on each departure. Left out on the portal: the agent does not see them. */
    seats?: Record<LegDirection, LegSeats>;
    /** This booking's guests, for the over-seats warning only. */
    bookingSeats?: number;
    /**
     * How many rooms the booking has: each takes the legs, and a private vehicle is charged for each. Leave out to say
     * nothing (the portal says it under the block).
     */
    rooms?: number;
    errors: Record<string, string | undefined>;
};

const DIRECTION_LABEL: Record<LegDirection, string> = { in: 'In', out: 'Out' };

const DATE_LABEL: Record<LegDirection, string> = {
    in: 'Arrival',
    out: 'Departure',
};

const NO_SEATS: Record<LegDirection, LegSeats> = {
    in: { seats: {}, cancelled: [], loaded: false },
    out: { seats: {}, cancelled: [], loaded: false },
};

/**
 * The Transport block of a new booking: the legs In and Out in two panels, each with Boat then Transfer so the rows
 * line up. Each leg is one row: its label on the left, its pick and details on the right. A mode the property does not use has no row. The legs are set on every room.
 * See docs/24-transportation/06-legs.md#booking-form.
 */
export function TransportLegsField({
    id,
    legs,
    onChange,
    hasBoats,
    departures,
    routes,
    currency,
    stayTimes,
    stayDates,
    seats = NO_SEATS,
    bookingSeats = 0,
    rooms = 0,
    errors,
}: Props) {
    const roadRoutes = routes.filter((route) => route.mode === 'road');
    const boatRoutes = routes.filter((route) => route.mode === 'boat');
    const hasMode = {
        boat: hasBoats,
        road: roadRoutes.length > 0,
    };

    return (
        <div className="grid items-start gap-6 sm:grid-cols-2">
            {(['in', 'out'] as const).map((direction) => (
                <section
                    key={direction}
                    aria-labelledby={`${id}-${direction}`}
                    className="flex flex-col gap-2"
                >
                    <h3
                        id={`${id}-${direction}`}
                        className="text-sm font-medium"
                    >
                        {DIRECTION_LABEL[direction]}
                        {stayDates !== undefined &&
                            stayDates[direction] !== '' && (
                                <span className="font-normal text-muted-foreground">
                                    {' · '}
                                    {DATE_LABEL[direction]}{' '}
                                    {formatBusinessDay(
                                        stayDates[direction],
                                        'short',
                                    )}
                                </span>
                            )}
                    </h3>
                    <div className="flex flex-col divide-y rounded-lg border bg-muted/30">
                        {FORM_ORDER.filter((mode) => hasMode[mode]).map(
                            (mode) =>
                                mode === 'boat' ? (
                                    <BoatLeg
                                        key={mode}
                                        id={`${id}-boat-${direction}`}
                                        value={legs.boat[direction]}
                                        onChange={(choice) =>
                                            onChange({
                                                ...legs,
                                                boat: {
                                                    ...legs.boat,
                                                    [direction]: choice,
                                                },
                                            })
                                        }
                                        departures={departures.filter(
                                            (departure) =>
                                                departure.direction ===
                                                direction,
                                        )}
                                        routes={boatRoutes}
                                        currency={currency}
                                        seats={seats[direction]}
                                        bookingSeats={bookingSeats}
                                        asksTime={stayTimes === null}
                                        error={legError(
                                            errors,
                                            'boat',
                                            direction,
                                        )}
                                        routeError={
                                            errors[
                                                `legs.boat.${direction}.transport_route_id`
                                            ]
                                        }
                                        timeError={
                                            errors[
                                                `legs.boat.${direction}.time`
                                            ]
                                        }
                                    />
                                ) : (
                                    <RoadLeg
                                        key={mode}
                                        id={`${id}-road-${direction}`}
                                        direction={direction}
                                        value={legs.road[direction]}
                                        onChange={(choice) =>
                                            onChange({
                                                ...legs,
                                                road: {
                                                    ...legs.road,
                                                    [direction]: choice,
                                                },
                                            })
                                        }
                                        routes={roadRoutes}
                                        currency={currency}
                                        stayTime={stayTimes?.[direction] ?? ''}
                                        rooms={rooms}
                                        errors={errors}
                                    />
                                ),
                        )}
                    </div>
                </section>
            ))}
        </div>
    );
}

/**
 * One leg in a panel: the mode's icon and name on the left (above on a phone), the pick and its details on the right.
 */
function LegRow({
    htmlFor,
    mode,
    children,
}: {
    htmlFor: string;
    mode: 'boat' | 'road';
    children: React.ReactNode;
}) {
    const Icon = mode === 'boat' ? Ship : Bus;

    return (
        <div className="flex flex-col gap-2 p-3 sm:flex-row sm:items-start sm:gap-3">
            <FieldLabel htmlFor={htmlFor} className="w-24 shrink-0 sm:h-8">
                <Icon aria-hidden className="size-3.5 text-muted-foreground" />
                {mode === 'boat' ? 'Boat' : 'Transfer'}
            </FieldLabel>
            <div className="flex min-w-0 flex-1 flex-col gap-3">{children}</div>
        </div>
    );
}

/**
 * A Boat pick: a departure with its seats, Charter or Own boat. A scheduled boat sets and locks the Stay row time
 * (the form does that). A charter picks its route when the property has more than one boat route; a charter or own boat
 * takes a note. A full boat shows a warning, and the form can still be saved.
 */
function BoatLeg({
    id,
    value,
    onChange,
    departures,
    routes,
    currency,
    seats,
    bookingSeats,
    error,
    routeError,
    timeError,
    asksTime,
}: {
    id: string;
    value: BoatLegChoice;
    onChange: (choice: BoatLegChoice) => void;
    departures: TransportDeparture[];
    routes: Route[];
    currency: App.Data.Property.CurrencyData | null;
    seats: LegSeats;
    bookingSeats: number;
    error?: string;
    routeError?: string;
    timeError?: string;
    /** No Stay row: a charter or own boat asks for its own time. */
    asksTime: boolean;
}) {
    const running = departures.filter(
        (departure) => !seats.cancelled.includes(departure.id),
    );
    const picked = departures.find(
        (departure) => String(departure.id) === value.value,
    );
    const warning =
        picked === undefined
            ? null
            : overSeatsMessage(
                  picked,
                  seats.loaded ? seats.seats : {},
                  bookingSeats,
              );
    const charter = value.value === 'charter';
    const pickRoute = charter && routes.length > 1;
    const charterRoute =
        routes.length === 1
            ? routes[0]
            : routes.find((route) => String(route.id) === value.route);

    return (
        <LegRow htmlFor={id} mode="boat">
            <Field data-invalid={!!error}>
                <EnumSelect
                    id={id}
                    aria-label="Boat"
                    options={boatOptions(running, seats.seats, seats.loaded)}
                    value={value.value}
                    onValueChange={(next) =>
                        onChange({
                            ...choiceOf(next, value.note),
                            route: next === 'charter' ? value.route : '',
                            time: value.time,
                        })
                    }
                    aria-invalid={!!error}
                />
                {warning !== null && (
                    <FieldDescription className="text-warning">
                        {warning}
                    </FieldDescription>
                )}
                {charter && !pickRoute && charterRoute !== undefined && (
                    <FieldDescription>
                        {transferPrice(charterRoute, 'private', currency)}
                    </FieldDescription>
                )}
                <FieldError>{error}</FieldError>
            </Field>
            {pickRoute && (
                <Field data-invalid={!!routeError}>
                    <FieldLabel htmlFor={`${id}-route`}>Route</FieldLabel>
                    <EnumSelect
                        id={`${id}-route`}
                        aria-label="Route"
                        placeholder="Pick a route"
                        options={routes.map((route) => ({
                            value: String(route.id),
                            label: route.name,
                            description: route.place,
                        }))}
                        value={value.route}
                        onValueChange={(route) => onChange({ ...value, route })}
                        aria-invalid={!!routeError}
                    />
                    {charterRoute !== undefined && (
                        <FieldDescription>
                            {transferPrice(charterRoute, 'private', currency)}
                        </FieldDescription>
                    )}
                    <FieldError>{routeError}</FieldError>
                </Field>
            )}
            {isTimed(value) && asksTime && (
                <Field data-invalid={!!timeError}>
                    <FieldLabel htmlFor={`${id}-time`}>Boat time</FieldLabel>
                    <Input
                        id={`${id}-time`}
                        type="time"
                        value={value.time}
                        onChange={(event) =>
                            onChange({ ...value, time: event.target.value })
                        }
                        aria-invalid={!!timeError}
                    />
                    <FieldError>{timeError}</FieldError>
                </Field>
            )}
            {isTimed(value) && (
                <Field>
                    <FieldLabel htmlFor={`${id}-note`}>Note</FieldLabel>
                    <Input
                        id={`${id}-note`}
                        value={value.note}
                        maxLength={200}
                        onChange={(event) =>
                            onChange({ ...value, note: event.target.value })
                        }
                    />
                </Field>
            )}
        </LegRow>
    );
}

/**
 * A Transfer pick: route and charge type in one select, then the pick-up time, flight and bags. The pick-up starts at
 * the arrival time less the drive (in) or the departure time (out).
 */
function RoadLeg({
    id,
    direction,
    value,
    onChange,
    routes,
    currency,
    stayTime,
    rooms,
    errors,
}: {
    id: string;
    direction: LegDirection;
    value: TransferChoice;
    onChange: (choice: TransferChoice) => void;
    routes: Route[];
    currency: App.Data.Property.CurrencyData | null;
    stayTime: string;
    rooms: number;
    errors: Record<string, string | undefined>;
}) {
    const key = `legs.road.${direction}`;
    const error = legError(errors, 'road', direction);
    const isPrivate = value.value.endsWith(':private');

    function pick(next: string) {
        if (next === '') {
            onChange(NO_TRANSFER);

            return;
        }

        const route = routeOf({ ...value, value: next }, routes);
        onChange({
            ...value,
            value: next,
            pickup_time:
                value.pickup_time === ''
                    ? defaultPickupTime(
                          direction,
                          stayTime,
                          route?.minutes ?? null,
                      )
                    : value.pickup_time,
        });
    }

    return (
        <LegRow htmlFor={id} mode="road">
            <Field data-invalid={!!error}>
                <EnumSelect
                    id={id}
                    aria-label="Transfer"
                    options={transferOptions(routes, currency)}
                    value={value.value}
                    onValueChange={pick}
                    aria-invalid={!!error}
                />
                {value.value !== '' && rooms > 1 && (
                    <FieldDescription>
                        {isPrivate
                            ? `Set on each of the ${rooms} rooms, and a private vehicle is charged for each.`
                            : `Set on each of the ${rooms} rooms.`}{' '}
                        Change one room on the Transport tab after saving.
                    </FieldDescription>
                )}
                <FieldError>{error}</FieldError>
            </Field>
            {value.value !== '' && (
                <div className="grid grid-cols-3 gap-3">
                    <Field data-invalid={!!errors[`${key}.time`]}>
                        <FieldLabel htmlFor={`${id}-time`}>Pick-up</FieldLabel>
                        <Input
                            id={`${id}-time`}
                            type="time"
                            value={value.pickup_time}
                            onChange={(event) =>
                                onChange({
                                    ...value,
                                    pickup_time: event.target.value,
                                })
                            }
                            aria-invalid={!!errors[`${key}.time`]}
                        />
                        <FieldError>{errors[`${key}.time`]}</FieldError>
                    </Field>
                    <Field data-invalid={!!errors[`${key}.flight_number`]}>
                        <FieldLabel htmlFor={`${id}-flight`}>Flight</FieldLabel>
                        <Input
                            id={`${id}-flight`}
                            value={value.flight_number}
                            maxLength={10}
                            placeholder="AK 6231"
                            onChange={(event) =>
                                onChange({
                                    ...value,
                                    flight_number: event.target.value,
                                })
                            }
                            aria-invalid={!!errors[`${key}.flight_number`]}
                        />
                        <FieldError>
                            {errors[`${key}.flight_number`]}
                        </FieldError>
                    </Field>
                    <Field data-invalid={!!errors[`${key}.bags`]}>
                        <FieldLabel htmlFor={`${id}-bags`}>Bags</FieldLabel>
                        <Input
                            id={`${id}-bags`}
                            type="number"
                            inputMode="numeric"
                            min={0}
                            max={99}
                            value={value.bags}
                            onChange={(event) =>
                                onChange({ ...value, bags: event.target.value })
                            }
                            aria-invalid={!!errors[`${key}.bags`]}
                        />
                        <FieldError>{errors[`${key}.bags`]}</FieldError>
                    </Field>
                </div>
            )}
        </LegRow>
    );
}
