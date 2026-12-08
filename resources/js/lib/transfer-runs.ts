/**
 * Groups the run sheet's transfers by their stored van run (`runId`), for the Vans board. The server stores the runs;
 * this adds what the board shows: the end time, pax against seats and the overlaps of one van.
 * See docs/24-transportation/09-transfers-page.md#vans-board-tab.
 */

export type RunTransfer = {
    id: number;
    runId: number | null;
    pickupTime: string;
    routeName: string;
    minutes: number | null;
    pax: number;
    vehicleId: number | null;
    driverId: number | null;
    guideId?: number | null;
};

export type RunVehicle = { id: number; seats: number | null };

/** A van job: the van out without guests from its leave time. It has no end time. */
export type RunJob = { id: number; vehicleId: number | null; leavesAt: string };

export type TransferRun<T extends RunTransfer> = {
    key: string;
    vehicleId: number;
    pickupTime: string;
    /** `HH:MM` when the route has a travel time, else null. */
    endsAt: string | null;
    routeName: string;
    driverIds: number[];
    /** The run's guide, the crew member not in charge; null when none. */
    guideId: number | null;
    transfers: T[];
    pax: number;
    seats: number | null;
    overSeats: boolean;
    /** Keys of the vehicle's other runs that overlap this one in time. */
    clashesWith: string[];
    /** Ids of the vehicle's jobs that leave while this run is on the road. */
    jobClashes: number[];
};

const toMinutes = (time: string) => {
    const [hours, minutes] = time.split(':').map(Number);

    return hours * 60 + minutes;
};

/**
 * Whether a job leaving at `leavesAt` falls in a run that starts at `start` and takes `minutes`: from the start up to,
 * not including, the end. A run with no travel time only covers its own minute.
 */
export function jobDuring(
    leavesAt: string,
    start: string,
    minutes: number | null,
): boolean {
    const at = toMinutes(leavesAt);
    const begin = toMinutes(start);

    return (
        at === begin || (minutes !== null && at > begin && at < begin + minutes)
    );
}

const toTime = (minutes: number) => {
    const day = ((minutes % 1440) + 1440) % 1440;

    return `${String(Math.floor(day / 60)).padStart(2, '0')}:${String(day % 60).padStart(2, '0')}`;
};

/**
 * The stored runs of each vehicle by pick-up time. A run with a driver but no vehicle is left out, as a transfer with
 * no van. A run's travel time is the longest route time of its transfers. Two runs of
 * one vehicle clash when one starts before the other ends; a run without a travel time only clashes with a run at the
 * same minute. A job of the vehicle clashes with a run that is on the road when it leaves (`jobDuring`).
 */
export function transferRuns<T extends RunTransfer>(
    transfers: T[],
    vehicles: RunVehicle[],
    jobs: RunJob[] = [],
): Map<number, TransferRun<T>[]> {
    const groups = new Map<string, T[]>();

    for (const transfer of transfers) {
        if (transfer.runId === null || transfer.vehicleId === null) {
            continue;
        }

        const key = String(transfer.runId);
        groups.set(key, [...(groups.get(key) ?? []), transfer]);
    }

    const byVehicle = new Map<number, TransferRun<T>[]>();

    for (const [key, group] of groups) {
        const first = group[0];
        const vehicleId = first.vehicleId as number;
        const seats =
            vehicles.find((vehicle) => vehicle.id === vehicleId)?.seats ?? null;
        const pax = group.reduce((sum, transfer) => sum + transfer.pax, 0);
        const travel = group.reduce<number | null>(
            (longest, transfer) =>
                transfer.minutes === null
                    ? longest
                    : Math.max(longest ?? 0, transfer.minutes),
            null,
        );

        byVehicle.set(vehicleId, [
            ...(byVehicle.get(vehicleId) ?? []),
            {
                key,
                vehicleId,
                pickupTime: first.pickupTime,
                endsAt:
                    travel === null
                        ? null
                        : toTime(toMinutes(first.pickupTime) + travel),
                routeName: first.routeName,
                driverIds: [
                    ...new Set(
                        group
                            .map((transfer) => transfer.driverId)
                            .filter((id): id is number => id !== null),
                    ),
                ],
                guideId: first.guideId ?? null,
                transfers: group,
                pax,
                seats,
                overSeats: seats !== null && pax > seats,
                clashesWith: [],
                jobClashes: jobs
                    .filter(
                        (job) =>
                            job.vehicleId === vehicleId &&
                            jobDuring(job.leavesAt, first.pickupTime, travel),
                    )
                    .map((job) => job.id),
            },
        ]);
    }

    /** Start and end of a run in minutes from midnight; an end past midnight counts on. */
    const span = (run: TransferRun<T>): [number, number] => {
        const begin = toMinutes(run.pickupTime);

        return [
            begin,
            run.endsAt === null
                ? begin
                : begin + ((toMinutes(run.endsAt) - begin + 1440) % 1440),
        ];
    };

    for (const runs of byVehicle.values()) {
        runs.sort((a, b) => a.pickupTime.localeCompare(b.pickupTime));

        for (const run of runs) {
            const [start, end] = span(run);

            run.clashesWith = runs
                .filter((other) => {
                    const [otherStart, otherEnd] = span(other);

                    return (
                        other.key !== run.key &&
                        (otherStart === start ||
                            (otherStart < end && start < otherEnd))
                    );
                })
                .map((other) => other.key);
        }
    }

    return byVehicle;
}
