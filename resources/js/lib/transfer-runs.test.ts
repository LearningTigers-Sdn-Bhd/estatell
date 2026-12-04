import { expect, test } from 'vite-plus/test';
import { jobDuring, transferRuns } from './transfer-runs';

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
