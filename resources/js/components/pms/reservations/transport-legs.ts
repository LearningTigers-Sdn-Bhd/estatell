import {
    isScheduled,
    NOT_SET,
    type BoatChoice,
} from '@/components/pms/reservations/boat-trips';
import {
    NO_TRANSFER,
    type TransferChoice,
} from '@/components/pms/transfer-picks';

export type LegMode = App.Enums.TransportMode;
export type LegDirection = App.Enums.TransportDirection;

/**
 * A boat pick of the Transport block: the Boat select and note, the route a charter takes ('' = the server picks), and
 * the time of a charter or own boat on a form with no Stay row (the portal).
 */
export type BoatLegChoice = BoatChoice & { route: string; time: string };

/** Part 2 on of a transfer in parts: a transfer pick and where it meets the part before. */
export type TransferPartChoice = TransferChoice & { handover_note: string };

/**
 * The four legs of a new booking, set on every room. A mode the property does not use stays at its empty choice.
 * `roadParts` holds parts 2 on of each transfer (staff form only). See docs/24-transportation/11-multi-leg-transfers.md.
 */
export type LegChoices = {
    boat: Record<LegDirection, BoatLegChoice>;
    road: Record<LegDirection, TransferChoice>;
    roadParts?: Record<LegDirection, TransferPartChoice[]>;
};

/** The most parts a transfer has (`SetTransportLeg::MAX_PARTS`). */
export const MAX_TRANSFER_PARTS = 5;

export const NO_TRANSFER_PART: TransferPartChoice = {
    value: '',
    pickup_time: '',
    flight_number: '',
    bags: '',
    handover_note: '',
};

export const NO_LEGS: LegChoices = {
    boat: {
        in: { ...NOT_SET, route: '', time: '' },
        out: { ...NOT_SET, route: '', time: '' },
    },
    road: { in: NO_TRANSFER, out: NO_TRANSFER },
    roadParts: { in: [], out: [] },
};

/**
 * The order of the legs in each booking form panel: Boat then Transfer, in and out, so the rows line up across the
 * panels. Saving still sets the legs in travel order (`SetTransportLegs::travelOrder()`).
 */
export const FORM_ORDER: LegMode[] = ['boat', 'road'];

/** One leg of the booking request, with the Transport tab's field names. */
export type LegPayload = {
    charge_type: App.Enums.TransportChargeType;
    transport_route_id: number | null;
    transport_departure_id: number | null;
    time: string | null;
    flight_number?: string | null;
    bags?: number | null;
    note: string | null;
    handover_note?: string | null;
};

export type LegsPayload = {
    boat: Record<LegDirection, LegPayload | null>;
    road: Record<LegDirection, LegPayload | null> & {
        in_parts?: LegPayload[];
        out_parts?: LegPayload[];
    };
};

/**
 * A boat leg of the request. A scheduled departure sends no time: the server takes it from the departure. A charter or
 * own boat sends the Stay row time (null on the portal, which sends the typed boat time), and a charter its route when
 * one was picked.
 */
export function boatLegPayload(
    choice: BoatLegChoice,
    stayTime: string | null,
): LegPayload | null {
    if (choice.value === '') {
        return null;
    }

    if (isScheduled(choice)) {
        return {
            charge_type: 'per_person',
            transport_route_id: null,
            transport_departure_id: Number(choice.value),
            time: null,
            note: null,
        };
    }

    const charter = choice.value === 'charter';
    const note = choice.note.trim();

    return {
        charge_type: charter ? 'private' : 'own',
        transport_route_id:
            charter && choice.route !== '' ? Number(choice.route) : null,
        transport_departure_id: null,
        time: stayTime ?? (choice.time === '' ? null : choice.time),
        note: note === '' ? null : note,
    };
}

/** A road leg of the request: the route and charge type of the pick ("4:per_person"), the pick-up time, flight and bags. */
export function roadLegPayload(choice: TransferChoice): LegPayload | null {
    if (choice.value === '') {
        return null;
    }

    const [routeId, chargeType] = choice.value.split(':');
    const flight = choice.flight_number.trim();

    return {
        charge_type: chargeType as App.Enums.TransportChargeType,
        transport_route_id: Number(routeId),
        transport_departure_id: null,
        time: choice.pickup_time,
        flight_number: flight === '' ? null : flight,
        bags: choice.bags === '' ? null : Number(choice.bags),
        note: null,
    };
}

/** Parts 2 on of a transfer: only when part 1 is set, and only the parts with a pick. */
function partsPayload(
    first: TransferChoice,
    parts: TransferPartChoice[] | undefined,
): LegPayload[] | undefined {
    if (first.value === '' || parts === undefined || parts.length === 0) {
        return undefined;
    }

    return parts.flatMap((part) => {
        const payload = roadLegPayload(part);
        const handover = part.handover_note.trim();

        return payload === null
            ? []
            : [
                  {
                      ...payload,
                      handover_note: handover === '' ? null : handover,
                  },
              ];
    });
}

/**
 * The `legs` of the booking request. The Stay row times are the arrival (In) and departure (Out) times; the portal has
 * none and passes null.
 */
export function legsPayload(
    legs: LegChoices,
    stayTimes: Record<LegDirection, string> | null,
): LegsPayload {
    return {
        boat: {
            in: boatLegPayload(legs.boat.in, stayTimes?.in ?? null),
            out: boatLegPayload(legs.boat.out, stayTimes?.out ?? null),
        },
        road: {
            in: roadLegPayload(legs.road.in),
            out: roadLegPayload(legs.road.out),
            in_parts: partsPayload(legs.road.in, legs.roadParts?.in),
            out_parts: partsPayload(legs.road.out, legs.roadParts?.out),
        },
    };
}

/** The error of one leg's pick: a refusal of the leg, or a field of it that the select stands for. */
export function legError(
    errors: Record<string, string | undefined>,
    mode: LegMode,
    direction: LegDirection,
): string | undefined {
    const key = `legs.${mode}.${direction}`;

    return (
        errors[key] ??
        errors[`${key}.charge_type`] ??
        errors[`${key}.transport_departure_id`] ??
        (mode === 'road' ? errors[`${key}.transport_route_id`] : undefined)
    );
}
