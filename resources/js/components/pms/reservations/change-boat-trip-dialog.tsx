import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { SearchableSelect } from '@/components/pms/searchable-select';
import {
    useFormOptions,
    KEEP_OPTIONS,
} from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { BookingBoatSelect } from '@/components/pms/reservations/booking-boat-select';
import {
    boatPickOptions,
    boatPickPayload,
    boatTripPayload,
    choiceFromTrip,
    departuresFor,
    isTimed,
    type BoatChoice,
    type TransportDeparture,
    type BoatPick,
    type BoatDirection,
    type BoatTripPayload,
} from '@/components/pms/reservations/boat-trips';
import { useBoatSeats } from '@/components/pms/reservations/use-boat-seats';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { set, clear } from '@/routes/reservations/units/transport';

/** The body of the leg route (`reservations.units.transport.set`) for a boat leg. */
type LegPayload = {
    charge_type: App.Enums.TransportChargeType;
    transport_departure_id: number | null;
    transport_route_id: number | null;
    boat_sailing_id?: number | null;
    time: string | null;
    note: string | null;
};

/** A boat pick as the leg route takes it. A charter keeps the boat route it has, if any. */
function legPayload(
    payload: BoatTripPayload,
    routeId: number | null,
): LegPayload {
    return {
        charge_type: payload.mode,
        transport_departure_id: payload.boat_departure_id,
        transport_route_id: payload.mode === 'private' ? routeId : null,
        ...(payload.boat_sailing_id === undefined
            ? {}
            : { boat_sailing_id: payload.boat_sailing_id }),
        time: payload.time,
        note: payload.note,
    };
}

/** What the Dialog reads of a unit, so the Boats board can open it for a row that has no unit data. */
type Unit = Pick<
    App.Data.Reservations.ReservationUnitData,
    | 'id'
    | 'roomType'
    | 'primaryGuest'
    | 'boatIn'
    | 'boatOut'
    | 'arrival'
    | 'departure'
    | 'arrivalTime'
    | 'departureTime'
>;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    unit: Unit;
    direction: BoatDirection;
    /** The available departures, or undefined while they load on open. */
    departures: TransportDeparture[] | undefined;
    /**
     * The Boat Trips board lists each boat of the date instead of each departure, so staff pick Boat 1 or Boat 2 of
     * one time. Undefined while they load. `boatKey` is the board group the row is on now.
     */
    boats?: { picks: BoatPick[] | undefined; boatKey: string | null };
    /**
     * The property's boat routes, for a charter (the Transport tab). With more than one, a charter picks its route; with
     * none sent the server keeps the charter's route or takes the one that serves this direction.
     */
    routes?: App.Data.Transfers.TransferRouteData[];
};

/**
 * Change one direction of a unit's boat trip from the unit panel. One select picks Not set, an available departure,
 * Charter or Own boat. A charter or own boat takes a time and a note. Not set clears the trip. The server refuses
 * a departure that is no longer available, and the error shows on the select.
 */
export function ChangeBoatTripDialog(props: Props) {
    return <ChangeBoatTripForm key={useFreshOnOpen(props.open)} {...props} />;
}

function ChangeBoatTripForm({
    open,
    onOpenChange,
    reservationId,
    unit,
    direction,
    departures,
    boats,
    routes,
}: Props) {
    const trip = direction === 'in' ? unit.boatIn : unit.boatOut;
    const stayTime = direction === 'in' ? unit.arrivalTime : unit.departureTime;
    const date = direction === 'in' ? unit.arrival : unit.departure;
    const [choice, setChoice] = useState<BoatChoice>(() =>
        boats !== undefined && trip?.mode === 'per_person'
            ? { value: boats.boatKey ?? '', note: '' }
            : choiceFromTrip(trip),
    );
    const [time, setTime] = useState(stayTime);
    const [routeId, setRouteId] = useState(
        trip?.routeId === null || trip?.routeId === undefined
            ? ''
            : String(trip.routeId),
    );
    const pickRoute =
        routes !== undefined && routes.length > 1 && choice.value === 'charter';
    const {
        seats,
        cancelled,
        loaded: seatsLoaded,
    } = useBoatSeats(direction, date);
    const form = useForm<LegPayload>({
        charge_type: 'per_person',
        transport_departure_id: null,
        transport_route_id: null,
        time: null,
        note: null,
    });
    const label = direction === 'in' ? 'Boat in' : 'Boat out';

    const loaded =
        boats === undefined
            ? departures !== undefined
            : boats.picks !== undefined;

    useFormOptions(
        open,
        loaded,
        boats === undefined ? 'boatDepartures' : 'boatPicks',
    );

    const params = {
        reservation: reservationId,
        unit: unit.id,
        mode: 'boat',
        direction,
    };
    const submit = () => {
        const options = {
            preserveScroll: true,
            except: KEEP_OPTIONS,
            onSuccess: () => onOpenChange(false),
        };
        const payload =
            boats === undefined || isTimed(choice)
                ? boatTripPayload(choice, time)
                : boatPickPayload(choice, boats.picks ?? []);

        if (payload === null) {
            router.delete(clear.url(params), options);

            return;
        }

        form.transform(() =>
            legPayload(
                payload,
                pickRoute && routeId !== ''
                    ? Number(routeId)
                    : (trip?.routeId ?? null),
            ),
        );
        form.put(set.url(params), options);
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title={`${label} · ${unit.roomType}`}
            description={unit.primaryGuest ?? undefined}
            errors={form.errors}
            onSubmit={submit}
            submitLabel={direction === 'in' ? 'Save boat in' : 'Save boat out'}
            processing={form.processing}
            loading={!loaded}
        >
            <BookingBoatSelect
                id={`change-boat-${direction}`}
                label={label}
                value={choice}
                onChange={setChoice}
                departures={departuresFor(departures ?? [], direction)}
                seats={seats}
                seatsLoaded={seatsLoaded}
                cancelled={cancelled}
                bookingSeats={0}
                error={
                    form.errors.transport_departure_id ??
                    form.errors.charge_type
                }
                options={
                    boats === undefined
                        ? undefined
                        : boatPickOptions(boats.picks ?? [], direction)
                }
            />
            {pickRoute && (
                <Field data-invalid={!!form.errors.transport_route_id}>
                    <FieldLabel htmlFor={`change-boat-${direction}-route`}>
                        Route
                    </FieldLabel>
                    <SearchableSelect
                        id={`change-boat-${direction}-route`}
                        name="transport_route_id"
                        placeholder="Pick a route"
                        options={(routes ?? []).map((route) => ({
                            value: String(route.id),
                            label: route.name,
                            description: route.place,
                        }))}
                        value={routeId}
                        onValueChange={setRouteId}
                        invalid={!!form.errors.transport_route_id}
                        clearable={false}
                    />
                    <FieldError>{form.errors.transport_route_id}</FieldError>
                </Field>
            )}
            {isTimed(choice) && (
                <Field data-invalid={!!form.errors.time}>
                    <FieldLabel htmlFor={`change-boat-${direction}-time`}>
                        Time
                    </FieldLabel>
                    <Input
                        id={`change-boat-${direction}-time`}
                        type="time"
                        value={time}
                        onChange={(event) => setTime(event.target.value)}
                        aria-invalid={!!form.errors.time}
                    />
                    <FieldError>{form.errors.time}</FieldError>
                </Field>
            )}
        </FormOverlay>
    );
}
