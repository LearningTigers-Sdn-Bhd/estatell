import { Bus, Plus, Ship, X } from 'lucide-react';
import { EnumSelect } from '@/components/pms/enum-select';
import { SearchableSelect } from '@/components/pms/searchable-select';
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
    MAX_TRANSFER_PARTS,
    NO_TRANSFER_PART,
    type BoatLegChoice,
    type LegChoices,
    type LegDirection,
    type TransferPartChoice,
} from '@/components/pms/reservations/transport-legs';
import {
    defaultPickupTime,
    NO_TRANSFER,
    routeOf,
    transferOptions,
    type TransferChoice,
} from '@/components/pms/transfer-picks';
import { transferPrice } from '@/components/pms/transfer-price';
import { Button } from '@/components/ui/button';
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
    /** Staff may add parts to a transfer ("Add next part"). The portal leaves it out: agents do not add parts. */
    allowsParts?: boolean;
    /** Type to search the transfer routes: the staff form. */
    searchable?: boolean;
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
    allowsParts = false,
    searchable = false,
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
                                        direction={direction}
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
                                    <RoadLegWithParts
                                        key={mode}
                                        id={`${id}-road-${direction}`}
                                        direction={direction}
                                        legs={legs}
                                        onChange={onChange}
                                        routes={roadRoutes}
                                        currency={currency}
                                        stayTime={stayTimes?.[direction] ?? ''}
                                        rooms={rooms}
                                        allowsParts={allowsParts}
                                        searchable={searchable}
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
    label,
    children,
}: {
    htmlFor: string;
    mode: 'boat' | 'road';
    /** Replaces "Boat" or "Transfer", such as "Part 2". */
    label?: string;
    children: React.ReactNode;
}) {
    const Icon = mode === 'boat' ? Ship : Bus;

    return (
        <div className="flex flex-col gap-2 p-3 sm:flex-row sm:items-start sm:gap-3">
            <FieldLabel htmlFor={htmlFor} className="w-24 shrink-0 sm:h-8">
                <Icon aria-hidden className="size-3.5 text-muted-foreground" />
                {label ?? (mode === 'boat' ? 'Boat' : 'Transfer')}
            </FieldLabel>
            <div className="flex min-w-0 flex-1 flex-col gap-3">{children}</div>
        </div>
    );
}

/**
 * A Boat pick: a departure with its seats, Charter or Own boat. A scheduled boat sets and locks the Stay row time
 * (the form does that), and a line under the pick says so, because the Stay row is far above. A charter picks its route when the property has more than one boat route; a charter or own boat
 * takes a note. A full boat shows a warning, and the form can still be saved.
 */
function BoatLeg({
    id,
    direction,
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
    direction: LegDirection;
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
                {picked !== undefined && !asksTime && (
                    <FieldDescription>
                        Sets the {DATE_LABEL[direction].toLowerCase()} time to{' '}
                        {picked.propertyTime}.
                    </FieldDescription>
                )}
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
    searchable,
    errors,
    errorKey,
    label,
    extra,
}: {
    id: string;
    direction: LegDirection;
    value: TransferChoice;
    onChange: (choice: TransferChoice) => void;
    routes: Route[];
    currency: App.Data.Property.CurrencyData | null;
    stayTime: string;
    rooms: number;
    searchable: boolean;
    errors: Record<string, string | undefined>;
    /** The request key of a part (`legs.road.in_parts.0`); part 1 is `legs.road.{direction}`. */
    errorKey?: string;
    /** "Part 2" for a part. */
    label?: string;
    /** More fields under the pick, such as a part's handover. */
    extra?: React.ReactNode;
}) {
    const key = errorKey ?? `legs.road.${direction}`;
    const error =
        errorKey === undefined
            ? legError(errors, 'road', direction)
            : (errors[key] ??
              errors[`${key}.charge_type`] ??
              errors[`${key}.transport_route_id`]);
    const options = transferOptions(routes, currency);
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
        <LegRow htmlFor={id} mode="road" label={label}>
            <Field data-invalid={!!error}>
                {searchable ? (
                    <SearchableSelect
                        id={id}
                        aria-label={label ?? 'Transfer'}
                        options={options}
                        value={value.value}
                        onValueChange={pick}
                        invalid={!!error}
                    />
                ) : (
                    <EnumSelect
                        id={id}
                        aria-label={label ?? 'Transfer'}
                        options={options}
                        value={value.value}
                        onValueChange={pick}
                        aria-invalid={!!error}
                    />
                )}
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
            {extra}
        </LegRow>
    );
}

/**
 * A Transfer pick and, on the staff form, its parts 2 on: each part a Transfer pick with a Handover field and a remove
 * button, and "Add next part" while part 1 is set and there are fewer than five. Removing part 1 ("No transfer") drops
 * the parts too. See docs/24-transportation/11-multi-leg-transfers.md.
 */
function RoadLegWithParts({
    id,
    direction,
    legs,
    onChange,
    routes,
    currency,
    stayTime,
    rooms,
    allowsParts,
    searchable,
    errors,
}: {
    id: string;
    direction: LegDirection;
    legs: LegChoices;
    onChange: (legs: LegChoices) => void;
    routes: Route[];
    currency: App.Data.Property.CurrencyData | null;
    stayTime: string;
    rooms: number;
    allowsParts: boolean;
    searchable: boolean;
    errors: Record<string, string | undefined>;
}) {
    const parts = legs.roadParts?.[direction] ?? [];
    const first = legs.road[direction];
    const setParts = (next: TransferPartChoice[]) =>
        onChange({
            ...legs,
            roadParts: {
                in: legs.roadParts?.in ?? [],
                out: legs.roadParts?.out ?? [],
                [direction]: next,
            },
        });

    return (
        <>
            <RoadLeg
                id={id}
                direction={direction}
                value={first}
                onChange={(choice) =>
                    onChange({
                        ...legs,
                        road: { ...legs.road, [direction]: choice },
                        roadParts: {
                            in: legs.roadParts?.in ?? [],
                            out: legs.roadParts?.out ?? [],
                            [direction]: choice.value === '' ? [] : parts,
                        },
                    })
                }
                routes={routes}
                currency={currency}
                stayTime={stayTime}
                rooms={rooms}
                searchable={searchable}
                errors={errors}
                label={parts.length > 0 ? 'Part 1' : undefined}
                extra={
                    allowsParts &&
                    first.value !== '' &&
                    parts.length === 0 && (
                        <AddPartButton
                            onClick={() => setParts([NO_TRANSFER_PART])}
                        />
                    )
                }
            />
            {allowsParts &&
                first.value !== '' &&
                parts.map((part, index) => {
                    const key = `legs.road.${direction}_parts.${index}`;
                    const replace = (next: TransferPartChoice) =>
                        setParts(
                            parts.map((candidate, at) =>
                                at === index ? next : candidate,
                            ),
                        );
                    const last = index === parts.length - 1;

                    return (
                        <RoadLeg
                            key={index}
                            id={`${id}-part-${index + 2}`}
                            direction={direction}
                            value={part}
                            onChange={(choice) =>
                                choice.value === ''
                                    ? setParts(
                                          parts.filter((_, at) => at !== index),
                                      )
                                    : replace({ ...part, ...choice })
                            }
                            routes={routes}
                            currency={currency}
                            stayTime=""
                            rooms={0}
                            searchable={searchable}
                            errors={errors}
                            errorKey={key}
                            label={`Part ${index + 2}`}
                            extra={
                                <>
                                    <Field
                                        data-invalid={
                                            !!errors[`${key}.handover_note`]
                                        }
                                    >
                                        <FieldLabel
                                            htmlFor={`${id}-part-${index + 2}-handover`}
                                        >
                                            Handover (optional)
                                        </FieldLabel>
                                        <Input
                                            id={`${id}-part-${index + 2}-handover`}
                                            maxLength={200}
                                            placeholder="e.g. Meet at Mile 32 Shell station, 11:30"
                                            value={part.handover_note}
                                            onChange={(event) =>
                                                replace({
                                                    ...part,
                                                    handover_note:
                                                        event.target.value,
                                                })
                                            }
                                            aria-invalid={
                                                !!errors[`${key}.handover_note`]
                                            }
                                        />
                                        <FieldError>
                                            {errors[`${key}.handover_note`]}
                                        </FieldError>
                                    </Field>
                                    <div className="flex gap-2">
                                        {last &&
                                            parts.length + 1 <
                                                MAX_TRANSFER_PARTS && (
                                                <AddPartButton
                                                    onClick={() =>
                                                        setParts([
                                                            ...parts,
                                                            NO_TRANSFER_PART,
                                                        ])
                                                    }
                                                />
                                            )}
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                setParts(
                                                    parts.filter(
                                                        (_, at) => at !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            <X />
                                            Remove part {index + 2}
                                        </Button>
                                    </div>
                                </>
                            }
                        />
                    );
                })}
        </>
    );
}

function AddPartButton({ onClick }: { onClick: () => void }) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="sm"
            className="self-start"
            onClick={onClick}
        >
            <Plus />
            Add next part
        </Button>
    );
}
