import { Head, Link, router } from '@inertiajs/react';
import {
    Bus,
    Check,
    ChevronLeft,
    ChevronRight,
    List,
    Plus,
    Settings2,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { BulkActionBar } from '@/components/pms/bulk-action-bar';
import { DatePicker } from '@/components/pms/date-picker';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import { ReportExportMenu } from '@/components/pms/reports/report-export-menu';
import { ReportLayoutSheet } from '@/components/pms/reports/report-layout-sheet';
import { RunJobsSection, jobName } from '@/components/pms/run-jobs-section';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { TransferRunGroup } from '@/components/pms/transfers/transfer-run-group';
import type { TransferGroup } from '@/components/pms/transfers/transfer-run-group';
import { TransferTickDialog } from '@/components/pms/transfers/transfer-tick-dialog';
import { VanJobDialog } from '@/components/pms/transfers/van-job-dialog';
import { VanRunDialog } from '@/components/pms/transfers/van-run-dialog';
import type { TransportPickOption } from '@/lib/transport-picks';
import { VansBoard } from '@/components/pms/transfers/vans-board';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button, buttonVariants } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    guestCount,
    jobDuring,
    nextRun,
    outsideRuns,
    transferRuns,
    transferTickWord,
} from '@/lib/transfer-runs';
import { index as routesIndex } from '@/routes/settings/transportation/routes';
import { index as vehiclesIndex } from '@/routes/settings/transportation/vehicles';
import { index, pdf, run, spreadsheet, tick } from '@/routes/transfers';
import {
    destroy as destroyJob,
    done as jobDone,
} from '@/routes/transfers/jobs';

type Row = App.Data.Transfers.TransferRunRowData;
type Vehicle = App.Data.Transfers.TransferVehicleData;
type Driver = App.Data.Transfers.TransferDriverData;
type Job = App.Data.Transfers.VanJobData;
type Layout = App.Data.Reports.ReportLayoutData;
type View = 'list' | 'vans';

type Props = {
    date: string;
    today: string;
    view: View;
    hasRoutes: boolean;
    rows: Row[];
    /** The van jobs of the date, by leave time. */
    jobs: Job[];
    /** From `RunJobType::options()`. */
    jobTypes: EnumOption[];
    canAssign: boolean;
    canEditColumns: boolean;
    layout: Layout;
    orientationOptions: EnumOption[];
    vehicles: Vehicle[];
    drivers: Driver[];
};

/** A run to change or empty from its ⋯ menu. */
type RunAction = Extract<TransferGroup, { kind: 'run' }>;

const TABS = [
    { value: 'list', label: 'List', icon: List },
    { value: 'vans', label: 'Vans board', icon: Bus },
] as const;

/** The List and Vans board tabs for a day, for the tab bar and the breadcrumbs. */
function transferTabs(date: string): TabLink[] {
    return TABS.map((tab) => ({
        ...tab,
        href: index.url(undefined, { query: { date, view: tab.value } }),
    }));
}

/** A `Y-m-d` date moved by whole days, in UTC so it never shifts. */
function shiftDay(date: string, days: number): string {
    const value = new Date(`${date}T00:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
}

/** "Van 1 · Din", or "No van or driver set". */
function vanJobCrewText(job: Job): string {
    if (job.vehicle === null && job.driver === null) {
        return 'No van or driver set';
    }

    return [job.vehicle ?? 'No van', job.driver].filter(Boolean).join(' · ');
}

function dayLabel(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

/** "Lodge van (Ali) collects at 12:30", or "Ah Seng (Kina Tours) collects at 12:30" in their own vehicle. */
function nextText(next: {
    vehicleLabel: string | null;
    driverLabel: string | null;
    run: { pickupTime: string };
}): string {
    const who =
        next.vehicleLabel === null
            ? next.driverLabel
            : next.driverLabel === null
              ? next.vehicleLabel
              : `${next.vehicleLabel} (${next.driverLabel})`;

    return `${who} collects at ${next.run.pickupTime}`;
}

/**
 * Front desk › Transfers: every road transfer of one date. The List tab groups them by stored van run, like the
 * sailings on Boat Trips, with No van yet last; the Vans board tab shows one card per van. Ticked rows go on one van
 * with Put on a van, or are marked arrived or left. Export Transfer Manifest prints the same transfers for the
 * drivers. See docs/24-transportation/09-transfers-page.md#list-tab.
 */
export default function TransfersIndex({
    date,
    today,
    view,
    hasRoutes,
    rows,
    jobs,
    jobTypes,
    canAssign,
    canEditColumns,
    layout,
    orientationOptions,
    vehicles,
    drivers,
}: Props) {
    const [layoutDraft, setLayoutDraft] = useState<Layout | null>(null);
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [putOnVan, setPutOnVan] = useState<Row[] | null>(null);
    const [changeRun, setChangeRun] = useState<RunAction | null>(null);
    const [removeRun, setRemoveRun] = useState<RunAction | null>(null);
    const [removing, setRemoving] = useState(false);
    const [busy, setBusy] = useState(false);
    const [jobOpen, setJobOpen] = useState(false);
    const [editJob, setEditJob] = useState<Job | null>(null);
    const [deleteJob, setDeleteJob] = useState<Job | null>(null);
    const [deleting, setDeleting] = useState(false);
    const [tickAsk, setTickAsk] = useState<{
        row: Row;
        ticked: boolean;
    } | null>(null);
    const lastView = useRef(`${date}|${view}`);

    // A new date or tab is a new list: drop the old ticks.
    if (lastView.current !== `${date}|${view}`) {
        lastView.current = `${date}|${view}`;

        if (selected.size > 0) {
            setSelected(new Set());
        }
    }

    const visit = (next: string) =>
        router.get(
            index.url(undefined, { query: { date: next, view } }),
            {},
            { preserveScroll: true, preserveState: true },
        );

    const vehicleItems = vehicles.map((vehicle) => ({
        id: vehicle.id,
        label: vehicle.plate
            ? `${vehicle.name} · ${vehicle.plate}`
            : vehicle.name,
        active: vehicle.active,
    }));
    const driverItems = drivers.map((driver) => ({
        id: driver.id,
        label: driver.label,
        active: driver.active,
    }));
    const vehiclePicks: TransportPickOption[] = vehicles.map((vehicle) => ({
        id: vehicle.id,
        name: vehicle.name,
        description:
            [
                vehicle.plate,
                vehicle.seats === null ? null : `${vehicle.seats} seats`,
            ]
                .filter(Boolean)
                .join(' · ') || undefined,
        active: vehicle.active,
    }));
    // A deleted person is never offered again, not even to turn back on.
    const driverPicks: TransportPickOption[] = drivers
        .filter((driver) => !driver.deleted)
        .map((driver) => ({
            id: driver.id,
            name: driver.name,
            description:
                [driver.phone, driver.subcontractor]
                    .filter(Boolean)
                    .join(' · ') || undefined,
            active: driver.active,
        }));

    const groups = ((): TransferGroup[] => {
        const outsideDrivers = new Set(
            drivers
                .filter((driver) => driver.subcontractor !== null)
                .map((driver) => driver.id),
        );
        const runs = [
            ...[...transferRuns(rows, vehicles, jobs).values()].flat(),
            ...outsideRuns(rows, outsideDrivers),
        ].sort(
            (a, b) =>
                a.pickupTime.localeCompare(b.pickupTime) ||
                Number(a.key) - Number(b.key),
        );
        const onRun = new Set(
            runs.flatMap((item) => item.transfers.map((row) => row.id)),
        );
        const noVan = rows.filter((row) => !onRun.has(row.id));
        const vehicleLabel = (id: number) =>
            vehicleItems.find((item) => item.id === id)?.label ?? '—';
        const driverLabel = (id: number | undefined) =>
            driverItems.find((item) => item.id === id)?.label ?? null;
        const outsourcedBy = (id: number | undefined) =>
            drivers.find((driver) => driver.id === id)?.subcontractor ?? null;

        const runGroups = runs.map((item) => ({
            kind: 'run' as const,
            key: item.key,
            rows: item.transfers,
            run: item,
            vehicleLabel:
                item.vehicleId === null ? null : vehicleLabel(item.vehicleId),
            driverLabel: driverLabel(item.driverIds[0]),
            driverName:
                drivers.find((driver) => driver.id === item.driverIds[0])
                    ?.name ?? null,
            outsourcedBy: outsourcedBy(item.driverIds[0]),
            guideLabel:
                item.guideId === null ? null : driverLabel(item.guideId),
        }));

        return [
            ...runGroups.map((group): TransferGroup => {
                const next = nextRun(group.rows, runGroups);

                return {
                    ...group,
                    next: next === null ? null : nextText(next),
                };
            }),
            ...(noVan.length > 0
                ? [
                      {
                          kind: 'no_van',
                          key: 'no_van',
                          rows: noVan,
                      } as TransferGroup,
                  ]
                : []),
        ];
    })();

    const picked = rows.filter((row) => selected.has(row.id));
    const pickedPax = guestCount(picked);
    const pickedWords = [...new Set(picked.map(transferTickWord))];
    const pickedWord = pickedWords.length === 1 ? pickedWords[0] : 'arrived';
    const guests = guestCount(rows);
    const trips = groups.filter((group) => group.kind === 'run').length;
    const noVanCount =
        groups.find((group) => group.kind === 'no_van')?.rows.length ?? 0;
    const summary = [
        `${guests} ${guests === 1 ? 'guest' : 'guests'}`,
        trips > 0 ? `${trips} ${trips === 1 ? 'trip' : 'trips'}` : null,
        noVanCount > 0
            ? `${noVanCount} ${noVanCount === 1 ? 'transfer' : 'transfers'} with no van yet`
            : null,
    ]
        .filter(Boolean)
        .join(' · ');
    const tabs = transferTabs(date);
    const seatsOf = (id: number) =>
        vehicles.find((vehicle) => vehicle.id === id)?.seats ?? null;
    /** The warning when the van has a job while these transfers are on the road. */
    const jobWarningFor =
        (targets: Row[]) =>
        (vehicleId: number, pickupTime: string | null): string | null => {
            const job = jobs.find(
                (item) =>
                    item.vehicleId === vehicleId &&
                    targets.some((row) =>
                        jobDuring(
                            item.leavesAt,
                            pickupTime ?? row.pickupTime,
                            row.minutes,
                        ),
                    ),
            );

            return job
                ? `${job.vehicle ?? 'This van'} is on a job at ${job.leavesAt} (${job.jobLabel}).`
                : null;
        };

    const toggle = (ids: number[], on: boolean) =>
        setSelected((current) => {
            const next = new Set(current);

            for (const id of ids) {
                if (on) {
                    next.add(id);
                } else {
                    next.delete(id);
                }
            }

            return next;
        });

    const clear = () => setSelected(new Set());

    const markPicked = () =>
        router.put(
            tick.url(),
            { transfer_ids: picked.map((row) => row.id), ticked: true },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: clear,
            },
        );

    const emptyRun = () => {
        if (removeRun === null) {
            return;
        }

        router.put(
            run.url(),
            {
                transfer_ids: removeRun.rows.map((row) => row.id),
                transfer_vehicle_id: null,
                transfer_driver_id: null,
                pickup_time: null,
            },
            {
                preserveScroll: true,
                onStart: () => setRemoving(true),
                onFinish: () => {
                    setRemoving(false);
                    setRemoveRun(null);
                },
            },
        );
    };

    const showListActions = view === 'list' && rows.length > 0;
    // Past dates are read only, except the ticks.
    const manage = canAssign && date >= today;
    const jobsSection =
        jobs.length > 0 ? (
            <RunJobsSection
                key="van_jobs"
                title="Van jobs"
                crewHeader="Van and driver"
                crewText={vanJobCrewText}
                doneUrl={(job) => jobDone.url({ run: job.id })}
                empty={null}
                jobs={jobs}
                alignWithTicks={canAssign}
                canTick={canAssign}
                canManage={manage}
                onEdit={setEditJob}
                onDelete={setDeleteJob}
            />
        ) : null;

    return (
        <>
            <Head title="Transfers" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Transfers"
                    description={
                        rows.length === 0
                            ? 'Road pick-ups and drop-offs of the day.'
                            : summary
                    }
                    actions={
                        showListActions ? (
                            <>
                                {canEditColumns && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setLayoutDraft(layout)}
                                    >
                                        <Settings2 data-icon="inline-start" />
                                        Columns
                                    </Button>
                                )}
                                <ReportExportMenu
                                    report="transfer-manifest"
                                    label="Export Transfer Manifest"
                                    dates={{ date }}
                                    sort="pickup"
                                    rowKeys={[]}
                                    pdfUrl={pdf.url()}
                                    spreadsheetUrl={spreadsheet.url()}
                                />
                            </>
                        ) : undefined
                    }
                />

                {!hasRoutes ? (
                    <EmptyState
                        icon={Bus}
                        title="No routes yet"
                        description="Add routes in Settings, Transportation."
                        action={
                            canEditColumns ? (
                                <Link
                                    href={routesIndex.url()}
                                    className={buttonVariants({
                                        variant: 'outline',
                                    })}
                                >
                                    <Settings2 data-icon="inline-start" />
                                    Open Transportation settings
                                </Link>
                            ) : undefined
                        }
                    />
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Previous day"
                                    onClick={() => visit(shiftDay(date, -1))}
                                >
                                    <ChevronLeft />
                                </Button>
                                <DatePicker
                                    value={date}
                                    onChange={(next) => next && visit(next)}
                                    className="w-auto"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Next day"
                                    onClick={() => visit(shiftDay(date, 1))}
                                >
                                    <ChevronRight />
                                </Button>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => visit(today)}
                            >
                                Today
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => visit(shiftDay(today, 1))}
                            >
                                Tomorrow
                            </Button>
                            {manage && (
                                <Button
                                    type="button"
                                    className="ml-auto"
                                    onClick={() => setJobOpen(true)}
                                >
                                    <Plus data-icon="inline-start" />
                                    Add job
                                </Button>
                            )}
                        </div>

                        <TabLinks
                            tabs={tabs}
                            activeTab={view}
                            className="flex flex-col gap-4"
                            panelWidth="full"
                            panelClassName="flex flex-col gap-4"
                        >
                            {view === 'vans' ? (
                                <VansBoard
                                    rows={rows}
                                    jobs={jobs}
                                    vehicles={vehicles}
                                    drivers={drivers}
                                    settingsUrl={
                                        canEditColumns
                                            ? vehiclesIndex.url()
                                            : null
                                    }
                                />
                            ) : rows.length === 0 && jobs.length === 0 ? (
                                <EmptyState
                                    icon={Bus}
                                    title={`No transfers on ${dayLabel(date)}.`}
                                    description="Set a room's transfers on the Transport tab of its booking."
                                />
                            ) : (
                                <div className="flex flex-col gap-3">
                                    {groups.map((group) => [
                                        group.kind === 'no_van' && jobsSection,
                                        <TransferRunGroup
                                            key={group.key}
                                            group={group}
                                            selected={selected}
                                            onSelect={toggle}
                                            canManage={canAssign}
                                            onTick={(row, ticked) =>
                                                setTickAsk({ row, ticked })
                                            }
                                            onChangeRun={() =>
                                                group.kind === 'run' &&
                                                setChangeRun(group)
                                            }
                                            onRemoveRun={() =>
                                                group.kind === 'run' &&
                                                setRemoveRun(group)
                                            }
                                            onPutOnVan={(row) =>
                                                setPutOnVan([row])
                                            }
                                        />,
                                    ])}
                                    {!groups.some(
                                        (group) => group.kind === 'no_van',
                                    ) && jobsSection}
                                </div>
                            )}
                        </TabLinks>
                    </>
                )}

                {view === 'list' && canAssign && (
                    <BulkActionBar
                        count={picked.length}
                        onClear={clear}
                        disabled={busy}
                        stackOnMobile
                    >
                        <span className="text-sm text-muted-foreground">
                            {pickedPax} pax
                        </span>
                        <Button
                            type="button"
                            disabled={busy}
                            focusableWhenDisabled
                            onClick={() => setPutOnVan(picked)}
                        >
                            <Bus data-icon="inline-start" />
                            Put on a van
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy}
                            focusableWhenDisabled
                            onClick={markPicked}
                        >
                            <Check data-icon="inline-start" />
                            Mark {pickedWord}
                        </Button>
                        <ReportExportMenu
                            report="transfer-manifest"
                            dates={{ date }}
                            sort="pickup"
                            rowKeys={picked.map((row) => String(row.id))}
                            pdfUrl={pdf.url()}
                            spreadsheetUrl={spreadsheet.url()}
                            side="top"
                        />
                    </BulkActionBar>
                )}
            </div>

            {canAssign && putOnVan !== null && (
                <VanRunDialog
                    open
                    onOpenChange={(open) => !open && setPutOnVan(null)}
                    transferIds={putOnVan.map((row) => row.id)}
                    jobWarning={jobWarningFor(putOnVan)}
                    pax={putOnVan.reduce((sum, row) => sum + row.pax, 0)}
                    seatsOf={seatsOf}
                    vehicleOptions={vehiclePicks}
                    driverOptions={driverPicks}
                    onDone={clear}
                />
            )}

            {canAssign && changeRun !== null && (
                <VanRunDialog
                    open
                    onOpenChange={(open) => !open && setChangeRun(null)}
                    title="Change van run"
                    submitLabel="Save run"
                    transferIds={changeRun.rows.map((row) => row.id)}
                    jobWarning={jobWarningFor(changeRun.rows)}
                    pax={changeRun.run.pax}
                    seatsOf={seatsOf}
                    vehicleOptions={vehiclePicks}
                    driverOptions={driverPicks}
                    initial={{
                        vehicleId: changeRun.run.vehicleId,
                        driverId: changeRun.run.driverIds[0] ?? null,
                        guideId: changeRun.run.guideId,
                        pickupTime: changeRun.run.pickupTime,
                    }}
                    onDone={clear}
                />
            )}

            {jobOpen && (
                <VanJobDialog
                    open
                    onOpenChange={setJobOpen}
                    date={date}
                    dateLabel={dayLabel(date)}
                    vehicles={vehiclePicks}
                    drivers={driverPicks}
                    jobTypes={jobTypes}
                />
            )}

            {editJob && (
                <VanJobDialog
                    open
                    onOpenChange={(open) => !open && setEditJob(null)}
                    date={date}
                    dateLabel={dayLabel(date)}
                    vehicles={vehiclePicks}
                    drivers={driverPicks}
                    jobTypes={jobTypes}
                    job={editJob}
                />
            )}

            <AlertDialog
                open={deleteJob !== null}
                onOpenChange={(open) => !open && setDeleteJob(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Delete the {deleteJob ? jobName(deleteJob) : ''}{' '}
                            job?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            It leaves the Transfers page for {dayLabel(date)}.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Keep job</AlertDialogCancel>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={deleting}
                            focusableWhenDisabled
                            onClick={() =>
                                deleteJob !== null &&
                                router.delete(
                                    destroyJob.url({ run: deleteJob.id }),
                                    {
                                        preserveScroll: true,
                                        onStart: () => setDeleting(true),
                                        onFinish: () => {
                                            setDeleting(false);
                                            setDeleteJob(null);
                                        },
                                    },
                                )
                            }
                        >
                            {deleting && <Spinner data-icon="inline-start" />}
                            Delete job
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <AlertDialog
                open={removeRun !== null}
                onOpenChange={(open) => !open && setRemoveRun(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Remove {removeRun?.rows.length}{' '}
                            {removeRun?.rows.length === 1
                                ? 'transfer'
                                : 'transfers'}{' '}
                            from{' '}
                            {removeRun?.vehicleLabel ?? removeRun?.driverLabel}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            They move to No van yet. Their times and charges
                            stay the same.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Keep</AlertDialogCancel>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={removing}
                            focusableWhenDisabled
                            onClick={emptyRun}
                        >
                            {removing && <Spinner data-icon="inline-start" />}
                            Remove
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <TransferTickDialog
                ask={tickAsk}
                onClose={() => setTickAsk(null)}
            />

            {canEditColumns && layoutDraft && (
                <ReportLayoutSheet
                    open
                    onOpenChange={(next) => {
                        if (!next) {
                            setLayoutDraft(null);
                        }
                    }}
                    report="transfer-manifest"
                    reportLabel="Transfer manifest"
                    saved={layout}
                    draft={layoutDraft}
                    onDraftChange={setLayoutDraft}
                    orientations={orientationOptions}
                    dates={{ date }}
                    onDone={() => setLayoutDraft(null)}
                    description="Choose the columns of the Transfer manifest, in the order they show, and how each aligns. Columns change the PDF, Excel and CSV. The page on screen stays the same."
                />
            )}
        </>
    );
}

TransfersIndex.layout = (props: Pick<Props, 'date' | 'view'>) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Transfers', href: index() }],
        transferTabs(props.date),
        props.view,
    ),
});
