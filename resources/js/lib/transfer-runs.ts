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
    /** Null on a run an outside driver makes in their own vehicle (`outsideRuns`). */
    vehicleId: number | null;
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

/** The transfers on a stored run, grouped by it. */
function byRun<T extends RunTransfer>(
    transfers: T[],
    matches: (transfer: T) => boolean,
): Map<string, T[]> {
    const groups = new Map<string, T[]>();

    for (const transfer of transfers) {
        if (transfer.runId === null || !matches(transfer)) {
            continue;
        }

        const key = String(transfer.runId);
        groups.set(key, [...(groups.get(key) ?? []), transfer]);
    }

    return groups;
}

/** The longest route time of the transfers, in minutes; null when none has one. */
function travelOf(transfers: RunTransfer[]): number | null {
    return transfers.reduce<number | null>(
        (longest, transfer) =>
            transfer.minutes === null
                ? longest
                : Math.max(longest ?? 0, transfer.minutes),
        null,
    );
}

/** One run without its van's seats and clashes. */
function runOf<T extends RunTransfer>(key: string, group: T[]): TransferRun<T> {
    const first = group[0];
    const travel = travelOf(group);

    return {
        key,
        vehicleId: first.vehicleId,
        pickupTime: first.pickupTime,
        endsAt:
            travel === null
                ? null
                : toTime(toMinutes(first.pickupTime) + travel),
        routeName: first.routeName,
        driverIds: first.driverId === null ? [] : [first.driverId],
        guideId: first.guideId ?? null,
        transfers: group,
        pax: group.reduce((sum, transfer) => sum + transfer.pax, 0),
        seats: null,
        overSeats: false,
        clashesWith: [],
        jobClashes: [],
    };
}

/**
 * The runs an outside driver makes with no van of the hotel set, by pick-up time: the driver brings their own vehicle, so
 * the run is arranged. `outsideDriverIds` are the drivers who work for a subcontractor.
 */
export function outsideRuns<T extends RunTransfer>(
    transfers: T[],
    outsideDriverIds: Set<number>,
): TransferRun<T>[] {
    const groups = byRun(
        transfers,
        (transfer) =>
            transfer.vehicleId === null &&
            transfer.driverId !== null &&
            outsideDriverIds.has(transfer.driverId),
    );

    return [...groups]
        .map(([key, group]) => runOf(key, group))
        .sort((a, b) => a.pickupTime.localeCompare(b.pickupTime));
}

/** The guests of the transfers, each room once: a room on two parts of one journey is the same guests. */
export function guestCount(
    transfers: { unitId: number; pax: number }[],
): number {
    const rooms = new Map(transfers.map((row) => [row.unitId, row.pax]));

    return [...rooms.values()].reduce((sum, pax) => sum + pax, 0);
}

type PartTransfer = {
    unitId: number;
    direction: string;
    part: number;
    partCount: number;
    handoverNote: string | null;
};

/** The value every item gives, or null when they differ. */
function shared<T, V>(items: T[], read: (item: T) => V): V | null {
    const value = items.length === 0 ? null : read(items[0]);

    return items.every((item) => read(item) === value) ? value : null;
}

/** "Part 1 of 2", or null on a transfer in one part. */
export function partLabel(
    transfer: Pick<PartTransfer, 'part' | 'partCount'>,
): string | null {
    return transfer.partCount > 1
        ? `Part ${transfer.part} of ${transfer.partCount}`
        : null;
}

/**
 * The part and the handover of a run, when every transfer on it has the same: the header says them once. A value the
 * transfers do not share is null, and each row says its own.
 */
export function runParts(transfers: PartTransfer[]): {
    part: string | null;
    handover: string | null;
} {
    return {
        part: shared(transfers, partLabel),
        handover: shared(transfers, (transfer) => transfer.handoverNote),
    };
}

/**
 * The run that takes every guest of this run on their next part, or null when they split up, when the next part has no
 * run in `groups`, or when this is the last part.
 */
export function nextRun<T extends PartTransfer, G extends { rows: T[] }>(
    transfers: T[],
    groups: G[],
): G | null {
    return shared(
        transfers,
        (transfer) =>
            groups.find((group) =>
                group.rows.some(
                    (row) =>
                        row.unitId === transfer.unitId &&
                        row.direction === transfer.direction &&
                        row.part === transfer.part + 1,
                ),
            ) ?? null,
    );
}

/**
 * The word of a transfer's tick: "left" going out, "handed over" for a part coming in that another part follows, else
 * "arrived".
 */
export function transferTickWord(
    transfer: Pick<PartTransfer, 'direction' | 'part' | 'partCount'>,
): 'left' | 'handed over' | 'arrived' {
    if (transfer.direction === 'out') {
        return 'left';
    }

    return transfer.part < transfer.partCount ? 'handed over' : 'arrived';
}

/**
 * The stored runs of each vehicle by pick-up time. A run with a driver but no vehicle is left out: it has no van yet, or
 * it is an outside driver's (`outsideRuns`). A run's travel time is the longest route time of its transfers. Two runs of
 * one vehicle clash when one starts before the other ends; a run without a travel time only clashes with a run at the
 * same minute. A job of the vehicle clashes with a run that is on the road when it leaves (`jobDuring`).
 */
export function transferRuns<T extends RunTransfer>(
    transfers: T[],
    vehicles: RunVehicle[],
    jobs: RunJob[] = [],
): Map<number, TransferRun<T>[]> {
    const groups = byRun(transfers, (transfer) => transfer.vehicleId !== null);
    const byVehicle = new Map<number, TransferRun<T>[]>();

    for (const [key, group] of groups) {
        const first = group[0];
        const vehicleId = first.vehicleId as number;
        const seats =
            vehicles.find((vehicle) => vehicle.id === vehicleId)?.seats ?? null;
        const run = runOf(key, group);
        const travel = travelOf(group);

        byVehicle.set(vehicleId, [
            ...(byVehicle.get(vehicleId) ?? []),
            {
                ...run,
                seats,
                overSeats: seats !== null && run.pax > seats,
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

/** What a board or a clash check needs of an activity trip (`ActivityTripData`). */
export type TripLike = {
    key: string;
    activity: string;
    leavesAt: string;
    minutes: number | null;
    runId: number | null;
    vehicleId: number | null;
    driverId: number | null;
    guideId: number | null;
    pax: number;
    bookings: { owner: string | null; reference: string }[];
};

/** An activity trip as one transfer of its van run: `tripKey` names the trip, and the id is negative so it never meets a leg's. */
export type TripTransfer = RunTransfer & {
    tripKey: string;
    guest: string | null;
    reference: string;
    part: number;
    partCount: number;
};

/**
 * The activity trips as transfers, so `transferRuns()` and `outsideRuns()` put each on its van run (one run per trip),
 * with its seats and clashes against the van's other runs and jobs. A trip with no van stays on no run. See
 * docs/24-transportation/12-activity-trips.md.
 */
export function tripTransfers(trips: TripLike[]): TripTransfer[] {
    return trips.map((trip, index) => {
        const owners = trip.bookings
            .map((booking) => booking.owner)
            .filter((owner): owner is string => owner !== null);

        return {
            id: -(index + 1),
            tripKey: trip.key,
            runId: trip.runId,
            pickupTime: trip.leavesAt,
            routeName: trip.activity,
            minutes: trip.minutes,
            pax: trip.pax,
            vehicleId: trip.vehicleId,
            driverId: trip.driverId,
            guideId: trip.guideId,
            guest: owners.length === 0 ? null : owners.join(', '),
            reference: trip.bookings
                .map((booking) => booking.reference)
                .join(', '),
            part: 1,
            partCount: 1,
        };
    });
}
