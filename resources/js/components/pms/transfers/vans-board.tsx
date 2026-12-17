import { Link } from '@inertiajs/react';
import { Bus, Check, Settings2, TriangleAlert } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import { Badge } from '@/components/ui/badge';
import { buttonVariants } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { outsideRuns, partLabel, transferRuns } from '@/lib/transfer-runs';
import type { TripTransfer } from '@/lib/transfer-runs';

/** A transfer, or an activity trip as one transfer of its run (`tripTransfers`). */
type Row = App.Data.Transfers.TransferRunRowData | TripTransfer;
type Vehicle = App.Data.Transfers.TransferVehicleData;
type Driver = App.Data.Transfers.TransferDriverData;
type Job = App.Data.Transfers.VanJobData;

/**
 * The Vans view of the run sheet: one card per vehicle with its runs of the day (time, route, pax against seats,
 * driver), a warning when a run is over the seats or overlaps another run of the same van, and the transfers with no
 * van yet. Activity trips come as transfers of their own runs. A run whose driver works for a subcontractor says "Outsourced: Kina Tours". Each van's jobs show among its
 * runs by time, with Done. Built from the run sheet rows and jobs; nothing is
 * loaded. See docs/24-transportation/09-transfers-page.md#vans-board-tab.
 */
export function VansBoard({
    rows,
    jobs,
    vehicles,
    drivers,
    settingsUrl,
}: {
    rows: Row[];
    jobs: Job[];
    vehicles: Vehicle[];
    drivers: Driver[];
    /** Settings › Transportation › Vehicles, for staff who may manage settings. */
    settingsUrl: string | null;
}) {
    const runs = transferRuns(rows, vehicles, jobs);
    const outside = outsideRuns(
        rows,
        new Set(
            drivers
                .filter((driver) => driver.subcontractor !== null)
                .map((driver) => driver.id),
        ),
    );
    const outsideIds = new Set(
        outside.flatMap((run) => run.transfers.map((row) => row.id)),
    );
    const unassigned = rows.filter(
        (row) => row.vehicleId === null && !outsideIds.has(row.id),
    );
    const jobsOf = (vehicleId: number) =>
        jobs.filter((job) => job.vehicleId === vehicleId);
    const shown = vehicles.filter(
        (vehicle) =>
            vehicle.active ||
            runs.has(vehicle.id) ||
            jobsOf(vehicle.id).length > 0,
    );
    const driverName = (id: number) =>
        drivers.find((driver) => driver.id === id)?.label ?? '—';
    const outsourcedBy = (driverIds: number[]) =>
        drivers.find((driver) => driver.id === driverIds[0])?.subcontractor ??
        null;

    if (shown.length === 0 && outside.length === 0) {
        return (
            <EmptyState
                icon={Bus}
                title="No vans yet"
                description="Add your vans in Settings, Transportation, Vehicles."
                action={
                    settingsUrl ? (
                        <Link
                            href={settingsUrl}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            <Settings2 data-icon="inline-start" />
                            Open Vehicles settings
                        </Link>
                    ) : undefined
                }
            />
        );
    }

    return (
        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            {shown.map((vehicle) => {
                const vehicleRuns = runs.get(vehicle.id) ?? [];
                const vehicleJobs = jobsOf(vehicle.id);
                const clashing = new Set(
                    vehicleRuns.flatMap((run) => run.jobClashes),
                );
                // Runs and jobs in one list, by time.
                const items = [
                    ...vehicleRuns.map((run) => ({
                        time: run.pickupTime,
                        key: `run:${run.key}`,
                        run,
                        job: null,
                    })),
                    ...vehicleJobs.map((job) => ({
                        time: job.leavesAt,
                        key: `job:${job.id}`,
                        run: null,
                        job,
                    })),
                ].sort((a, b) => a.time.localeCompare(b.time));

                return (
                    <Card key={vehicle.id} size="sm">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                {vehicle.name}
                                {vehicle.plate && (
                                    <span className="font-normal text-muted-foreground">
                                        {vehicle.plate}
                                    </span>
                                )}
                                {vehicle.seats !== null && (
                                    <Badge variant="outline">
                                        {vehicle.seats} seats
                                    </Badge>
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-col gap-3">
                            {items.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Free all day.
                                </p>
                            )}
                            {items.map(({ key, run, job }) =>
                                job !== null ? (
                                    <div
                                        key={key}
                                        className="flex flex-col gap-1 rounded-md border border-dashed p-2"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-medium tabular-nums">
                                                {job.leavesAt} {job.jobLabel}
                                            </span>
                                            {job.done && (
                                                <span className="inline-flex items-center gap-1 text-sm text-success">
                                                    <Check
                                                        aria-hidden
                                                        className="size-4"
                                                    />
                                                    Done
                                                </span>
                                            )}
                                        </div>
                                        <span className="text-xs text-muted-foreground">
                                            {[
                                                job.driver ?? 'No driver',
                                                job.note,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                        {clashing.has(job.id) && (
                                            <span className="flex items-center gap-1 text-xs text-warning">
                                                <TriangleAlert className="size-3.5" />
                                                The van is on a run at this time
                                            </span>
                                        )}
                                    </div>
                                ) : (
                                    <div
                                        key={key}
                                        className="flex flex-col gap-1 rounded-md border p-2"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-medium tabular-nums">
                                                {run.pickupTime}
                                                {run.endsAt && `–${run.endsAt}`}
                                            </span>
                                            <span
                                                className={
                                                    run.overSeats
                                                        ? 'text-sm font-medium text-warning tabular-nums'
                                                        : 'text-sm tabular-nums'
                                                }
                                            >
                                                {run.pax}
                                                {run.seats !== null &&
                                                    ` / ${run.seats}`}{' '}
                                                pax
                                            </span>
                                        </div>
                                        <span className="text-sm">
                                            {run.routeName}
                                        </span>
                                        {outsourcedBy(run.driverIds) && (
                                            <span className="text-xs font-medium">
                                                Outsourced:{' '}
                                                {outsourcedBy(run.driverIds)}
                                            </span>
                                        )}
                                        <span className="text-xs text-muted-foreground">
                                            {run.driverIds.length === 0
                                                ? 'No driver'
                                                : run.driverIds
                                                      .map(driverName)
                                                      .join(', ')}
                                            {run.guideId !== null &&
                                                ` · Guide: ${driverName(run.guideId)}`}{' '}
                                            ·{' '}
                                            {run.transfers
                                                .map(
                                                    (transfer) =>
                                                        transfer.guest ??
                                                        transfer.reference,
                                                )
                                                .join(', ')}
                                        </span>
                                        {run.clashesWith.length > 0 && (
                                            <span className="flex items-center gap-1 text-xs text-warning">
                                                <TriangleAlert className="size-3.5" />
                                                Overlaps another run of this van
                                            </span>
                                        )}
                                        {run.jobClashes.length > 0 && (
                                            <span className="flex items-center gap-1 text-xs text-warning">
                                                <TriangleAlert className="size-3.5" />
                                                The van has a job during this
                                                run
                                            </span>
                                        )}
                                    </div>
                                ),
                            )}
                        </CardContent>
                    </Card>
                );
            })}
            {outside.length > 0 && (
                <Card size="sm">
                    <CardHeader>
                        <CardTitle>Outside vehicles</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-3">
                        {outside.map((run) => (
                            <div
                                key={run.key}
                                className="flex flex-col gap-1 rounded-md border p-2"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span className="font-medium tabular-nums">
                                        {run.pickupTime}
                                        {run.endsAt && `–${run.endsAt}`}
                                    </span>
                                    <span className="text-sm tabular-nums">
                                        {run.pax} pax
                                    </span>
                                </div>
                                <span className="text-sm">{run.routeName}</span>
                                <span className="text-xs font-medium">
                                    Outsourced: {outsourcedBy(run.driverIds)}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {[
                                        ...run.driverIds.map(driverName),
                                        run.transfers
                                            .map(
                                                (row) =>
                                                    row.guest ?? row.reference,
                                            )
                                            .join(', '),
                                    ].join(' · ')}
                                </span>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            )}
            {unassigned.length > 0 && (
                <Card size="sm">
                    <CardHeader>
                        <CardTitle>No van yet</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-col gap-1 text-sm">
                        {unassigned.map((row) => (
                            <span key={row.id} className="tabular-nums">
                                {row.pickupTime} · {row.routeName} ·{' '}
                                {row.guest ?? row.reference} · {row.pax} pax
                                {partLabel(row) && ` · ${partLabel(row)}`}
                            </span>
                        ))}
                    </CardContent>
                </Card>
            )}
        </div>
    );
}
