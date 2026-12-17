import { expect, test } from 'vite-plus/test';
import {
    guestCount,
    jobDuring,
    nextRun,
    outsideRuns,
    runParts,
    transferRuns,
    transferTickWord,
    tripTransfers,
} from './transfer-runs';

const transfer = (
    id: number,
    pickupTime: string,
    attributes: Partial<{
        runId: number | null;
        routeName: string;
        minutes: number | null;
        pax: number;
        vehicleId: number | null;
        driverId: number | null;
    }> = {},
) => ({
    id,
    pickupTime,
    runId: id,
    routeName: 'Airport to hotel',
    minutes: 45,
    pax: 2,
    vehicleId: 1,
    driverId: 7,
    ...attributes,
});

test('transfers on one stored run make one run, with the pax against the seats', () => {
    const runs = transferRuns(
        [
            transfer(1, '10:00', { pax: 6, runId: 10 }),
            transfer(2, '10:00', { pax: 5, runId: 10 }),
            transfer(3, '10:00', { vehicleId: null, runId: null }),
            transfer(4, '10:00', { vehicleId: null, runId: 11 }),
        ],
        [{ id: 1, seats: 10 }],
    ).get(1)!;

    expect(runs).toHaveLength(1);
    expect(runs[0].transfers.map((item) => item.id)).toEqual([1, 2]);
    expect(runs[0].pax).toBe(11);
    expect(runs[0].overSeats).toBe(true);
    expect(runs[0].endsAt).toBe('10:45');
    expect(runs[0].driverIds).toEqual([7]);
});

test('runs of one van that overlap in time clash, and runs after the van is back do not', () => {
    const runs = transferRuns(
        [
            transfer(1, '10:00', { minutes: 90 }),
            transfer(2, '11:00', {
                routeName: 'Hotel to airport',
                minutes: 20,
            }),
            transfer(3, '11:30', { routeName: 'Sepilok to Kinabatangan' }),
            transfer(4, '10:00', { vehicleId: 2 }),
        ],
        [
            { id: 1, seats: 10 },
            { id: 2, seats: null },
        ],
    );
    const van = runs.get(1)!;

    expect(van.map((run) => run.pickupTime)).toEqual([
        '10:00',
        '11:00',
        '11:30',
    ]);
    expect(van[0].clashesWith).toEqual([van[1].key]);
    expect(van[1].clashesWith).toEqual([van[0].key]);
    expect(van[2].clashesWith).toEqual([]);
    expect(runs.get(2)![0].overSeats).toBe(false);
});

test('a run with no travel time only clashes with a run at the same minute', () => {
    const van = transferRuns(
        [
            transfer(1, '10:00', { minutes: null }),
            transfer(2, '10:00', { minutes: null, routeName: 'Jetty' }),
            transfer(3, '10:30', { minutes: null, routeName: 'Town' }),
        ],
        [{ id: 1, seats: 10 }],
    ).get(1)!;

    expect(van[0].clashesWith).toEqual([van[1].key]);
    expect(van[2].clashesWith).toEqual([]);
});

test('a job clashes with a run of its van that is on the road when it leaves', () => {
    expect(jobDuring('10:00', '10:00', null)).toBe(true);
    expect(jobDuring('10:30', '10:00', 45)).toBe(true);
    expect(jobDuring('10:45', '10:00', 45)).toBe(false);
    expect(jobDuring('10:30', '10:00', null)).toBe(false);

    const runs = transferRuns(
        [transfer(1, '10:00')],
        [{ id: 1, seats: 10 }],
        [
            { id: 5, vehicleId: 1, leavesAt: '10:30' },
            { id: 6, vehicleId: 1, leavesAt: '11:00' },
            { id: 7, vehicleId: 2, leavesAt: '10:30' },
        ],
    ).get(1)!;

    expect(runs[0].jobClashes).toEqual([5]);
});

test('an outside driver with no van makes a run; our own driver with no van does not', () => {
    const runs = outsideRuns(
        [
            transfer(1, '12:00', { vehicleId: null, driverId: 9, runId: 2 }),
            transfer(2, '10:00', { vehicleId: null, driverId: 9, runId: 1 }),
            transfer(3, '10:00', { vehicleId: null, driverId: 9, runId: 1 }),
            transfer(4, '10:00', { vehicleId: null, driverId: 7, runId: 3 }),
            transfer(5, '10:00', { vehicleId: 1, driverId: 9, runId: 4 }),
            transfer(6, '10:00', { vehicleId: null, driverId: 9, runId: null }),
        ],
        new Set([9]),
    );

    expect(runs.map((run) => run.transfers.map((row) => row.id))).toEqual([
        [2, 3],
        [1],
    ]);
    expect(runs[0].vehicleId).toBeNull();
    expect(runs[0].pax).toBe(4);
});

const part = (unitId: number, number: number, partCount = 2) => ({
    unitId,
    pax: 2,
    direction: 'in',
    part: number,
    partCount,
    handoverNote: number === 2 ? 'Mile 32' : null,
});

test('a room on two parts of one journey counts its guests once', () => {
    expect(guestCount([part(1, 1), part(2, 1), part(1, 2), part(2, 2)])).toBe(
        4,
    );
});

test('a run says its part and handover once, unless its transfers differ', () => {
    expect(runParts([part(1, 2), part(2, 2)])).toEqual({
        part: 'Part 2 of 2',
        handover: 'Mile 32',
    });
    expect(runParts([part(1, 2), part(2, 1, 1)])).toEqual({
        part: null,
        handover: null,
    });
});

test('the next run is named only when every guest goes on to the same one', () => {
    const first = { rows: [part(1, 1), part(2, 1)] };
    const together = { rows: [part(1, 2), part(2, 2)] };

    expect(nextRun(first.rows, [first, together])).toBe(together);
    expect(nextRun(together.rows, [first, together])).toBeNull();
    expect(
        nextRun(first.rows, [
            first,
            { rows: [part(1, 2)] },
            { rows: [part(2, 2)] },
        ]),
    ).toBeNull();
});

test('a part coming in is handed over until the last one arrives', () => {
    expect(transferTickWord(part(1, 1))).toBe('handed over');
    expect(transferTickWord(part(1, 2))).toBe('arrived');
    expect(transferTickWord({ ...part(1, 1), direction: 'out' })).toBe('left');
});

test("an activity trip on a van is a run of its own that clashes with the van's other runs", () => {
    const trips = tripTransfers([
        {
            key: '4.2026-10-14.09:00-13:00',
            activity: 'Sightseeing van',
            leavesAt: '09:00',
            minutes: 240,
            runId: 90,
            vehicleId: 1,
            driverId: 2,
            guideId: null,
            pax: 5,
            bookings: [
                { owner: 'Tan Wei Ling', reference: 'TAN-0042' },
                { owner: null, reference: 'EV-0007' },
            ],
        },
    ]);
    const runs = transferRuns(
        [...trips, transfer(1, '10:00', { runId: 7 })],
        [{ id: 1, seats: 4 }],
    ).get(1);

    expect(trips[0]).toMatchObject({
        id: -1,
        tripKey: '4.2026-10-14.09:00-13:00',
        guest: 'Tan Wei Ling',
        reference: 'TAN-0042, EV-0007',
    });
    expect(
        runs?.map((run) => [
            run.key,
            run.endsAt,
            run.overSeats,
            run.clashesWith,
        ]),
    ).toEqual([
        ['90', '13:00', true, ['7']],
        ['7', '10:45', false, ['90']],
    ]);
});
