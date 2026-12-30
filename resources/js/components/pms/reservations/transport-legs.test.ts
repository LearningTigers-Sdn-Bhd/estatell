import { describe, expect, test } from 'vite-plus/test';
import { bookingPayload, emptyLine, type BookingForm } from './booking-lines';
import { legError, legsPayload, NO_LEGS } from './transport-legs';

const stayTimes = { in: '09:45', out: '10:15' };

describe('the legs of a new booking', () => {
    test('a transfer sends its later parts with their handover, and none without a first part', () => {
        const part = (value: string, time: string, handover: string) => ({
            value,
            pickup_time: time,
            flight_number: '',
            bags: '',
            handover_note: handover,
        });
        const legs = {
            ...NO_LEGS,
            road: {
                ...NO_LEGS.road,
                in: {
                    value: '4:per_person',
                    pickup_time: '06:00',
                    flight_number: '',
                    bags: '',
                },
            },
            roadParts: {
                in: [
                    part('5:included', '11:30', ' Mile 32 '),
                    part('', '', ''),
                ],
                out: [part('5:included', '09:00', '')],
            },
        };

        const payload = legsPayload(legs, stayTimes);

        expect(payload.road.in_parts).toEqual([
            {
                charge_type: 'included',
                transport_route_id: 5,
                transport_departure_id: null,
                time: '11:30',
                flight_number: null,
                bags: null,
                note: null,
                handover_note: 'Mile 32',
            },
        ]);
        expect(payload.road.out_parts).toBeUndefined();
    });

    test('a scheduled boat sends its departure and no time', () => {
        const payload = legsPayload(
            {
                ...NO_LEGS,
                boat: {
                    ...NO_LEGS.boat,
                    in: { value: '12', note: 'x', route: '3', time: '' },
                },
            },
            stayTimes,
        );

        expect(payload.boat.in).toEqual({
            charge_type: 'per_person',
            transport_route_id: null,
            transport_departure_id: 12,
            time: null,
            note: null,
        });
        expect(payload.boat.out).toBeNull();
        expect(payload.road).toEqual({ in: null, out: null });
    });

    test('a charter sends its route, the Stay row time and its note', () => {
        const payload = legsPayload(
            {
                ...NO_LEGS,
                boat: {
                    ...NO_LEGS.boat,
                    out: {
                        value: 'charter',
                        note: ' Late ',
                        route: '3',
                        time: '',
                    },
                },
            },
            stayTimes,
        );

        expect(payload.boat.out).toEqual({
            charge_type: 'private',
            transport_route_id: 3,
            transport_departure_id: null,
            time: '10:15',
            note: 'Late',
        });
    });

    test('a charter without a picked route and an own boat send no route', () => {
        const payload = legsPayload(
            {
                ...NO_LEGS,
                boat: {
                    in: { value: 'charter', note: '', route: '', time: '' },
                    out: { value: 'own', note: '   ', route: '', time: '' },
                },
            },
            stayTimes,
        );

        expect(payload.boat.in?.transport_route_id).toBeNull();
        expect(payload.boat.out).toMatchObject({
            charge_type: 'own',
            transport_route_id: null,
            note: null,
        });
    });

    test('a road leg sends its route, charge type, pick-up time, flight and bags', () => {
        const payload = legsPayload(
            {
                ...NO_LEGS,
                road: {
                    ...NO_LEGS.road,
                    in: {
                        value: '4:private',
                        pickup_time: '07:30',
                        flight_number: ' AK 6231 ',
                        bags: '2',
                    },
                },
            },
            stayTimes,
        );

        expect(payload.road.in).toEqual({
            charge_type: 'private',
            transport_route_id: 4,
            transport_departure_id: null,
            time: '07:30',
            flight_number: 'AK 6231',
            bags: 2,
            note: null,
        });
    });

    test('an error shows under its leg', () => {
        expect(legError({ 'legs.boat.in': 'Full.' }, 'boat', 'in')).toBe(
            'Full.',
        );
        expect(
            legError(
                { 'legs.road.out.transport_route_id': 'Pick a route.' },
                'road',
                'out',
            ),
        ).toBe('Pick a route.');
        expect(legError({ 'legs.boat.in': 'Full.' }, 'boat', 'out')).toBe(
            undefined,
        );
    });
});

test('the portal has no Stay row: a charter or own boat sends its typed time', () => {
    const payload = legsPayload(
        {
            ...NO_LEGS,
            boat: {
                in: { value: 'own', note: '', route: '', time: '08:15' },
                out: { value: 'charter', note: '', route: '', time: '' },
            },
        },
        null,
    );

    expect(payload.boat.in?.time).toBe('08:15');
    expect(payload.boat.out?.time).toBeNull();
});

describe('the booking payload', () => {
    const base: BookingForm = {
        stay_type: 'overnight',
        start_time: '',
        booking_source_id: '1',
        external_reference: '',
        arrival_date: '2026-10-20',
        departure_date: '2026-10-22',
        arrival_time: '15:00',
        departure_time: '11:00',
        group_name: '',
        company_id: '',
        credit_override_reason: '',
        billing_mode: 'master_pays',
        collected_taxes_payer: '',
        notes: '',
        guests: [],
        lines: [emptyLine()],
        legs: NO_LEGS,
    };
    const roomTypes = [
        {
            id: 1,
            name: 'Deluxe',
            isBed: false,
            maxAdults: 2,
            maxChildren: 2,
            enteredPlanId: null,
        },
    ];
    const legs = {
        ...NO_LEGS,
        boat: {
            ...NO_LEGS.boat,
            out: { value: 'own', note: '', route: '', time: '' },
        },
    };

    test('an overnight booking sends its legs with the Stay row times', () => {
        const payload = bookingPayload({ ...base, legs }, roomTypes, true);

        expect(payload.legs?.boat.out?.time).toBe('11:00');
    });

    test('a day use booking sends no legs', () => {
        const payload = bookingPayload(
            { ...base, stay_type: 'day_use', legs },
            roomTypes,
            true,
        );

        expect(payload.legs).toBeNull();
    });
});
