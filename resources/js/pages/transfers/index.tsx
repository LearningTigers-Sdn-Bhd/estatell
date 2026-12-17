import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Bus,
    Check,
    ChevronLeft,
    ChevronRight,
    List,
    Plus,
    Settings2,
    X,
} from 'lucide-react';
import { Fragment, useRef, useState } from 'react';
import { BulkActionBar } from '@/components/pms/bulk-action-bar';
import { DatePicker } from '@/components/pms/date-picker';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { FilterMenu, FilterTickMenu } from '@/components/pms/filter-menu';
import { PageHeader } from '@/components/pms/page-header';
import { ReportExportMenu } from '@/components/pms/reports/report-export-menu';
import { ReportLayoutSheet } from '@/components/pms/reports/report-layout-sheet';
import { RunJobsSection, jobName } from '@/components/pms/run-jobs-section';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import type { TabLink } from '@/components/pms/tab-links';
import { ActivityTripGroup } from '@/components/pms/transfers/activity-trip-group';
import type { ActivityTripGroupData } from '@/components/pms/transfers/activity-trip-group';
import { TransferRunGroup } from '@/components/pms/transfers/transfer-run-group';
import type { TransferGroup } from '@/components/pms/transfers/transfer-run-group';
import { TransferTickDialog } from '@/components/pms/transfers/transfer-tick-dialog';
import { TimeFilterMenu } from '@/components/pms/transfers/time-filter-menu';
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
    NO_FILTERS,
    NONE,
    TRIP_TYPES,
    TRANSFER_SORTS,
    byDate,
    hasFilters,
    jobMatchesFilters,
    matchesFilters,
    readTransferFilters,
    sortRuns,
    writeTransferFilters,
} from '@/lib/transfer-filters';
import type { TransferFilters, TransferSort } from '@/lib/transfer-filters';
import {
    guestCount,
    jobDuring,
    nextRun,
    outsideRuns,
    transferRuns,
    transferTickWord,
    tripTransfers,
} from '@/lib/transfer-runs';
import type { RunTransfer } from '@/lib/transfer-runs';
import { index as routesIndex } from '@/routes/settings/transportation/routes';
import { index as vehiclesIndex } from '@/routes/settings/transportation/vehicles';
import {
    activityTrip,
    index,
    pdf,
    run,
    spreadsheet,
    tick,
} from '@/routes/transfers';
import {
    destroy as destroyJob,
    done as jobDone,
} from '@/routes/transfers/jobs';

type Row = App.Data.Transfers.TransferRunRowData;
type Vehicle = App.Data.Transfers.TransferVehicleData;
type Driver = App.Data.Transfers.TransferDriverData;
type Job = App.Data.Transfers.VanJobData;
type Trip = App.Data.Transfers.ActivityTripData;
/** A group of the List tab: a van run, No van yet, or an activity trip. */
type ListGroup = TransferGroup | ActivityTripGroupData;
type Layout = App.Data.Reports.ReportLayoutData;
type View = 'list' | 'vans';

type Props = {
    /** The first date of the List tab's range, or the Vans board's date. */
    date: string;
    /** The last date of the range, both included; the same as `date` for one day and on the Vans board. */
    to: string;
    /** The longest range, counting both ends. */
    maxDays: number;
    today: string;
    view: View;
    hasRoutes: boolean;
    rows: Row[];
    /** The booked sessions of the activities that need a van, by date and time. */
    activityTrips: Trip[];
    /** The van jobs of the dates, by date and leave time. */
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

/** The most transfers an export takes by id (`ExportReportRequest::MAX_ROW_KEYS`). */
const MAX_EXPORT_ROWS = 500;

/** The List and Vans board tabs for the dates, for the tab bar and the breadcrumbs. The Vans board shows one day. */
function transferTabs(date: string, to: string): TabLink[] {
    return TABS.map((tab) => ({
        ...tab,
        href: index.url(undefined, {
            query:
                tab.value === 'list' && to !== date
                    ? { date, to, view: tab.value }
                    : { date, view: tab.value },
        }),
    }));
}

/** The whole days from one `Y-m-d` date to another. */
function daysBetween(from: string, to: string): number {
    return Math.round(
        (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) /
            86_400_000,
    );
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

/** "Wed 14 Oct", for the day headings of a range. */
function dayHeading(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
}

/** What the filters read of an activity trip: the van's time, crew and van, and the activity as route and destination. */
function tripFilterValues(trip: Trip) {
    return {
        direction: 'activity' as const,
        pickupTime: trip.leavesAt,
        driverId: trip.driverId,
        guideId: trip.guideId,
        vehicleId: trip.vehicleId,
        routeName: trip.activity,
        destination: trip.activity,
    };
}

/** The guests of the transfers, counted day by day: a room that comes and goes in the range counts on both days. */
function guestsByDay(rows: Row[]): number {
    return byDate(rows).reduce((sum, [, day]) => sum + guestCount(day), 0);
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
 * Front desk › Transfers: every road transfer of a date range. The List tab shows the range day by day and groups each
 * day by stored van run, like the sailings on Boat Trips, with No van yet last; its filters and sort run in the browser
 * and live in the URL. The Vans board tab shows one card per van for one day. Ticked rows go on one van with Put on a
 * van, or are marked arrived or left. Export Transfer Manifest prints the transfers the list shows, in its order, for
 * the drivers. See docs/24-transportation/09-transfers-page.md#list-tab.
 */
export default function TransfersIndex({
    date,
    to,
    maxDays,
    today,
    view,
    hasRoutes,
    rows,
    activityTrips,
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
    const [tripVan, setTripVan] = useState<Trip | null>(null);
    const [removeTrip, setRemoveTrip] = useState<ActivityTripGroupData | null>(
        null,
    );
    const [tickAsk, setTickAsk] = useState<{
        row: Row;
        ticked: boolean;
    } | null>(null);
    const { url } = usePage();
    const { filters, sort } = readTransferFilters(
        new URL(url, 'http://localhost').searchParams,
    );
    const filtered = view === 'list' && hasFilters(filters);
    const viewKey = `${date}|${to}|${view}|${JSON.stringify(filters)}`;
    const lastView = useRef(viewKey);

    // New dates, a new tab or new filters make a new list: drop the old ticks.
    if (lastView.current !== viewKey) {
        lastView.current = viewKey;

        if (selected.size > 0) {
            setSelected(new Set());
        }
    }

    /** Loads other dates, keeping the filters and sort. The Vans board takes one date. */
    const visit = (from: string, last: string = from) => {
        const target = new URL(url, 'http://localhost');
        target.searchParams.set('date', from);
        target.searchParams.set('view', view);

        if (view === 'list' && last !== from) {
            target.searchParams.set('to', last);
        } else {
            target.searchParams.delete('to');
        }

        router.get(
            `${target.pathname}${target.search}`,
            {},
            { preserveScroll: true, preserveState: true },
        );
    };

    /** Changes the filters or sort on the loaded list: the URL changes, no request is made. */
    const refine = (next: TransferFilters, nextSort: TransferSort = sort) => {
        const target = writeTransferFilters(
            new URL(url, 'http://localhost'),
            next,
            nextSort,
        );

        router.replace({
            url: `${target.pathname}${target.search}`,
            props: (current) => current,
            preserveScroll: true,
            preserveState: true,
        });
    };
    const rangeDays = daysBetween(date, to) + 1;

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

    const outsideDrivers = new Set(
        drivers
            .filter((driver) => driver.subcontractor !== null)
            .map((driver) => driver.id),
    );
    const vehicleLabel = (id: number) =>
        vehicleItems.find((item) => item.id === id)?.label ?? '—';
    const driverLabel = (id: number | null | undefined) =>
        driverItems.find((item) => item.id === id)?.label ?? null;
    const driverName = (id: number | null | undefined) =>
        drivers.find((driver) => driver.id === id)?.name ?? null;
    const outsourcedBy = (id: number | undefined) =>
        drivers.find((driver) => driver.id === id)?.subcontractor ?? null;

    /**
     * The groups of one day: its stored van runs and its activity trips (by the sort), then No van yet. A run shows whole
     * when one of its transfers passes the filters, so its pax and seats stay true; No van yet keeps only the transfers
     * that pass. Runs are grouped day by day, so runs of one van on two days never clash. An activity trip on a van counts
     * in the clashes and seats as a run of its own (`tripTransfers`).
     */
    const groupsOf = (
        dayRows: Row[],
        dayJobs: Job[],
        dayTrips: Trip[],
    ): ListGroup[] => {
        const runs = [
            ...[...transferRuns(dayRows, vehicles, dayJobs).values()].flat(),
            ...outsideRuns(dayRows, outsideDrivers),
        ];
        const withTrips = new Map(
            [
                ...transferRuns<RunTransfer>(
                    [...dayRows, ...tripTransfers(dayTrips)],
                    vehicles,
                    dayJobs,
                ).values(),
            ]
                .flat()
                .map((run) => [run.key, run]),
        );
        const onRun = new Set(
            runs.flatMap((item) => item.transfers.map((row) => row.id)),
        );
        const noVan = dayRows.filter(
            (row) => !onRun.has(row.id) && matchesFilters(row, filters),
        );

        const runGroups = runs.map((item) => {
            const counted = withTrips.get(item.key);

            return {
                kind: 'run' as const,
                key: item.key,
                rows: item.transfers,
                run: counted
                    ? {
                          ...item,
                          clashesWith: counted.clashesWith,
                          jobClashes: counted.jobClashes,
                      }
                    : item,
                vehicleLabel:
                    item.vehicleId === null
                        ? null
                        : vehicleLabel(item.vehicleId),
                driverLabel: driverLabel(item.driverIds[0]),
                driverName: driverName(item.driverIds[0]),
                outsourcedBy: outsourcedBy(item.driverIds[0]),
                guideLabel:
                    item.guideId === null ? null : driverLabel(item.guideId),
            };
        });
        const tripGroups = dayTrips
            .filter((trip) => matchesFilters(tripFilterValues(trip), filters))
            .map((trip): ActivityTripGroupData => {
                const run =
                    trip.runId === null
                        ? undefined
                        : withTrips.get(String(trip.runId));

                return {
                    kind: 'activity',
                    key: `trip:${trip.key}`,
                    trip,
                    vehicleLabel:
                        trip.vehicleId === null
                            ? null
                            : vehicleLabel(trip.vehicleId),
                    driverName: driverName(trip.driverId),
                    guideLabel:
                        trip.guideId === null
                            ? null
                            : driverLabel(trip.guideId),
                    outsourcedBy: outsourcedBy(trip.driverId ?? undefined),
                    seats: run?.seats ?? null,
                    overSeats: run?.overSeats ?? false,
                    clashes: (run?.clashesWith.length ?? 0) > 0,
                    jobClash: (run?.jobClashes.length ?? 0) > 0,
                };
            });
        const shown = sortRuns(
            [
                ...runGroups
                    .filter((group) =>
                        group.rows.some((row) => matchesFilters(row, filters)),
                    )
                    .map((group): ListGroup => {
                        const next = nextRun(group.rows, runGroups);

                        return {
                            ...group,
                            next: next === null ? null : nextText(next),
                        };
                    }),
                ...tripGroups,
            ],
            sort,
            (group) =>
                group.kind === 'activity'
                    ? {
                          key: String(group.trip.runId ?? 0),
                          pickupTime: group.trip.leavesAt,
                          driver: group.driverName,
                          guide: driverName(group.trip.guideId),
                          vehicle: group.vehicleLabel,
                          route: group.trip.activity,
                          destination: group.trip.activity,
                      }
                    : group.kind === 'run'
                      ? {
                            key: group.key,
                            pickupTime: group.run.pickupTime,
                            driver: group.driverName,
                            guide: driverName(group.run.guideId),
                            vehicle: group.vehicleLabel,
                            route: group.run.routeName,
                            destination: group.rows[0].destination,
                        }
                      : {
                            key: '0',
                            pickupTime: '',
                            driver: null,
                            guide: null,
                            vehicle: null,
                            route: '',
                            destination: '',
                        },
        );

        return [
            ...shown,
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
    };

    const rowsByDay = new Map(byDate(rows));
    const tripsByDay = new Map(byDate(activityTrips));
    const jobsByDay = new Map(
        byDate(jobs.filter((job) => jobMatchesFilters(job, filters))),
    );
    const days = [
        ...new Set([
            ...rowsByDay.keys(),
            ...jobsByDay.keys(),
            ...tripsByDay.keys(),
        ]),
    ]
        .sort()
        .map((day) => ({
            date: day,
            groups: groupsOf(
                rowsByDay.get(day) ?? [],
                jobsByDay.get(day) ?? [],
                tripsByDay.get(day) ?? [],
            ),
            jobs: jobsByDay.get(day) ?? [],
        }))
        .filter((day) => day.groups.length > 0 || day.jobs.length > 0);
    const groups = days.flatMap((day) => day.groups);
    /** The transfers the list shows, in its order: the export prints these. */
    const shownRows = groups.flatMap((group) =>
        group.kind === 'activity' ? [] : group.rows,
    );
    const shownTrips = groups.flatMap((group) =>
        group.kind === 'activity' ? [group.trip] : [],
    );
    /** Guests of the groups shown on a day: the rooms' guests, and the people of each activity trip. */
    const guestsOf = (dayGroups: ListGroup[]) =>
        guestsByDay(
            dayGroups.flatMap((group) =>
                group.kind === 'activity' ? [] : group.rows,
            ),
        ) +
        dayGroups.reduce(
            (sum, group) =>
                sum + (group.kind === 'activity' ? group.trip.pax : 0),
            0,
        );

    const picked = shownRows.filter((row) => selected.has(row.id));
    const pickedPax = guestCount(picked);
    const pickedWords = [...new Set(picked.map(transferTickWord))];
    const pickedWord = pickedWords.length === 1 ? pickedWords[0] : 'arrived';
    const guests = days.reduce((sum, day) => sum + guestsOf(day.groups), 0);
    const trips = groups.filter((group) => group.kind === 'run').length;
    const activityTripCount = shownTrips.length;
    const noVanCount = groups
        .filter((group) => group.kind === 'no_van')
        .reduce((sum, group) => sum + group.rows.length, 0);
    const summary = [
        `${guests} ${guests === 1 ? 'guest' : 'guests'}`,
        trips > 0 ? `${trips} ${trips === 1 ? 'trip' : 'trips'}` : null,
        activityTripCount > 0
            ? `${activityTripCount} ${activityTripCount === 1 ? 'activity trip' : 'activity trips'}`
            : null,
        noVanCount > 0
            ? `${noVanCount} ${noVanCount === 1 ? 'transfer' : 'transfers'} with no van yet`
            : null,
        filtered ? `filtered from ${rows.length + activityTrips.length}` : null,
    ]
        .filter(Boolean)
        .join(' · ');
    /**
     * Filters or a sort make the export send the shown transfers in order, an activity trip as its bookings
     * (`activity-{booking id}`); else it prints every transfer and activity trip of the dates.
     */
    const exportKeys =
        filtered || sort !== 'time'
            ? groups.flatMap((group) =>
                  group.kind === 'activity'
                      ? group.trip.bookings.map(
                            (booking) => `activity-${booking.id}`,
                        )
                      : group.rows.map((row) => String(row.id)),
              )
            : [];
    const exportDates: Record<string, string> =
        to === date ? { date } : { date, to };
    const exportBlocked =
        exportKeys.length > MAX_EXPORT_ROWS
            ? `Narrow the filters or dates to export at most ${MAX_EXPORT_ROWS} transfers.`
            : undefined;
    /** The values of the filter menus, from the loaded transfers. */
    const crewOptions = (
        ids: (number | null)[],
        noneLabel: string,
    ): EnumOption[] => [
        ...[...new Set(ids.filter((id): id is number => id !== null))]
            .map((id) => ({
                value: String(id),
                label: driverLabel(id) ?? 'Unknown',
            }))
            .sort((a, b) => a.label.localeCompare(b.label)),
        ...(ids.includes(null) ? [{ value: NONE, label: noneLabel }] : []),
    ];
    const textOptions = (values: string[]): EnumOption[] =>
        [...new Set(values)]
            .sort((a, b) => a.localeCompare(b))
            .map((value) => ({ value, label: value }));
    const filterSources = [
        ...rows,
        ...activityTrips.map((trip) => tripFilterValues(trip)),
    ];
    const vehicleIds = filterSources.map((row) => row.vehicleId);
    const filterMenus: {
        key:
            | 'types'
            | 'drivers'
            | 'guides'
            | 'vehicles'
            | 'routes'
            | 'destinations';
        label: string;
        options: EnumOption[];
    }[] = [
        { key: 'types', label: 'Type', options: TRIP_TYPES },
        {
            key: 'drivers',
            label: 'Driver',
            options: crewOptions(
                filterSources.map((row) => row.driverId),
                'No driver',
            ),
        },
        {
            key: 'guides',
            label: 'Guide',
            options: crewOptions(
                filterSources.map((row) => row.guideId),
                'No guide',
            ),
        },
        {
            key: 'vehicles',
            label: 'Vehicle',
            options: [
                ...[...new Set(vehicleIds.filter((id) => id !== null))]
                    .map((id) => ({
                        value: String(id),
                        label: vehicleLabel(id as number),
                    }))
                    .sort((a, b) => a.label.localeCompare(b.label)),
                ...(vehicleIds.includes(null)
                    ? [{ value: NONE, label: 'No van' }]
                    : []),
            ],
        },
        {
            key: 'routes',
            label: 'Route',
            options: textOptions(filterSources.map((row) => row.routeName)),
        },
        {
            key: 'destinations',
            label: 'Destination',
            options: textOptions(filterSources.map((row) => row.destination)),
        },
    ];
    const tabs = transferTabs(date, to);
    const seatsOf = (id: number) =>
        vehicles.find((vehicle) => vehicle.id === id)?.seats ?? null;
    /** The warning when the van has a job while these transfers are on the road. */
    const jobWarningFor =
        (
            targets: {
                date: string;
                pickupTime: string;
                minutes: number | null;
            }[],
        ) =>
        (vehicleId: number, pickupTime: string | null): string | null => {
            const job = jobs.find(
                (item) =>
                    item.vehicleId === vehicleId &&
                    targets.some(
                        (row) =>
                            item.date === row.date &&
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

    const showListActions =
        view === 'list' && (shownRows.length > 0 || shownTrips.length > 0);
    // Past dates are read only, except the ticks. A job is added for one day.
    const manage = canAssign && date >= today && to === date;
    const jobsSection = (day: string, dayJobs: Job[]) =>
        dayJobs.length > 0 ? (
            <RunJobsSection
                key={`van_jobs_${day}`}
                title="Van jobs"
                crewHeader="Van and driver"
                crewText={vanJobCrewText}
                doneUrl={(job) => jobDone.url({ run: job.id })}
                empty={null}
                jobs={dayJobs}
                alignWithTicks={canAssign}
                canTick={canAssign}
                canManage={canAssign && day >= today}
                onEdit={setEditJob}
                onDelete={setDeleteJob}
            />
        ) : null;
    const rangeText =
        to === date ? dayLabel(date) : `${dayLabel(date)} to ${dayLabel(to)}`;

    return (
        <>
            <Head title="Transfers" />
            <div className="flex flex-1 flex-col gap-4 p-4">
                <PageHeader
                    title="Transfers"
                    description={
                        rows.length === 0 && activityTrips.length === 0
                            ? to === date
                                ? 'Road pick-ups and drop-offs of the day.'
                                : 'Road pick-ups and drop-offs of the dates.'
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
                                    dates={exportDates}
                                    sort="pickup"
                                    rowKeys={exportKeys}
                                    blockedReason={exportBlocked}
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
                                    aria-label={
                                        rangeDays > 1
                                            ? 'Previous dates'
                                            : 'Previous day'
                                    }
                                    onClick={() =>
                                        visit(
                                            shiftDay(date, -rangeDays),
                                            shiftDay(to, -rangeDays),
                                        )
                                    }
                                >
                                    <ChevronLeft />
                                </Button>
                                {view === 'list' ? (
                                    <DateRangePicker
                                        from={date}
                                        to={to}
                                        onChange={(from, last) =>
                                            from && visit(from, last || from)
                                        }
                                        maxDays={maxDays}
                                        aria-label="Transfer dates"
                                        className="w-auto"
                                    />
                                ) : (
                                    <DatePicker
                                        value={date}
                                        onChange={(next) => next && visit(next)}
                                        className="w-auto"
                                    />
                                )}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label={
                                        rangeDays > 1
                                            ? 'Next dates'
                                            : 'Next day'
                                    }
                                    onClick={() =>
                                        visit(
                                            shiftDay(date, rangeDays),
                                            shiftDay(to, rangeDays),
                                        )
                                    }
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

                        {view === 'list' &&
                            (rows.length > 0 ||
                                activityTrips.length > 0 ||
                                filtered) && (
                                <div className="flex flex-wrap items-center gap-2">
                                    {filterMenus.map((menu) => (
                                        <Fragment key={menu.key}>
                                            <FilterTickMenu
                                                label={menu.label}
                                                options={menu.options}
                                                value={filters[menu.key]}
                                                onChange={(next) =>
                                                    refine({
                                                        ...filters,
                                                        [menu.key]: next,
                                                    })
                                                }
                                            />
                                            {menu.key === 'types' && (
                                                <TimeFilterMenu
                                                    value={filters}
                                                    onChange={(next) =>
                                                        refine({
                                                            ...filters,
                                                            ...next,
                                                        })
                                                    }
                                                />
                                            )}
                                        </Fragment>
                                    ))}
                                    <FilterMenu
                                        label="Sort by"
                                        options={TRANSFER_SORTS}
                                        value={sort}
                                        onValueChange={(next) =>
                                            refine(
                                                filters,
                                                next as TransferSort,
                                            )
                                        }
                                    />
                                    {filtered && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() => refine(NO_FILTERS)}
                                        >
                                            <X data-icon="inline-start" />
                                            Clear filters
                                        </Button>
                                    )}
                                </div>
                            )}

                        <TabLinks
                            tabs={tabs}
                            activeTab={view}
                            className="flex flex-col gap-4"
                            panelWidth="full"
                            panelClassName="flex flex-col gap-4"
                        >
                            {view === 'vans' ? (
                                <VansBoard
                                    rows={[
                                        ...rows,
                                        ...tripTransfers(activityTrips),
                                    ]}
                                    jobs={jobs}
                                    vehicles={vehicles}
                                    drivers={drivers}
                                    settingsUrl={
                                        canEditColumns
                                            ? vehiclesIndex.url()
                                            : null
                                    }
                                />
                            ) : rows.length === 0 &&
                              jobs.length === 0 &&
                              activityTrips.length === 0 ? (
                                <EmptyState
                                    icon={Bus}
                                    title={`No transfers on ${rangeText}.`}
                                    description="Set a room's transfers on the Transport tab of its booking."
                                />
                            ) : days.length === 0 ? (
                                <EmptyState
                                    icon={Bus}
                                    title="No transfers match these filters."
                                    description={`Nothing on ${rangeText} has the picked values.`}
                                    action={
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => refine(NO_FILTERS)}
                                        >
                                            <X data-icon="inline-start" />
                                            Clear filters
                                        </Button>
                                    }
                                />
                            ) : (
                                <div className="flex flex-col gap-6">
                                    {days.map((day) => (
                                        <section
                                            key={day.date}
                                            aria-label={
                                                to === date
                                                    ? undefined
                                                    : dayHeading(day.date)
                                            }
                                            className="flex flex-col gap-3"
                                        >
                                            {to !== date && (
                                                <h2 className="text-base font-semibold">
                                                    {dayHeading(day.date)}
                                                    <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                        {(() => {
                                                            const dayGuests =
                                                                guestsOf(
                                                                    day.groups,
                                                                );

                                                            return `${dayGuests} ${dayGuests === 1 ? 'guest' : 'guests'}`;
                                                        })()}
                                                    </span>
                                                </h2>
                                            )}
                                            {day.groups.map((group) => [
                                                group.kind === 'no_van' &&
                                                    jobsSection(
                                                        day.date,
                                                        day.jobs,
                                                    ),
                                                group.kind === 'activity' ? (
                                                    <ActivityTripGroup
                                                        key={group.key}
                                                        group={group}
                                                        canManage={
                                                            canAssign &&
                                                            day.date >= today
                                                        }
                                                        onPutOnVan={() =>
                                                            setTripVan(
                                                                group.trip,
                                                            )
                                                        }
                                                        onRemove={() =>
                                                            setRemoveTrip(group)
                                                        }
                                                    />
                                                ) : (
                                                    <TransferRunGroup
                                                        key={group.key}
                                                        group={group}
                                                        selected={selected}
                                                        onSelect={toggle}
                                                        canManage={canAssign}
                                                        onTick={(row, ticked) =>
                                                            setTickAsk({
                                                                row,
                                                                ticked,
                                                            })
                                                        }
                                                        onChangeRun={() =>
                                                            group.kind ===
                                                                'run' &&
                                                            setChangeRun(group)
                                                        }
                                                        onRemoveRun={() =>
                                                            group.kind ===
                                                                'run' &&
                                                            setRemoveRun(group)
                                                        }
                                                        onPutOnVan={(row) =>
                                                            setPutOnVan([row])
                                                        }
                                                    />
                                                ),
                                            ])}
                                            {!day.groups.some(
                                                (group) =>
                                                    group.kind === 'no_van',
                                            ) &&
                                                jobsSection(day.date, day.jobs)}
                                        </section>
                                    ))}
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
                            dates={exportDates}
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

            {canAssign && tripVan !== null && (
                <VanRunDialog
                    open
                    onOpenChange={(open) => !open && setTripVan(null)}
                    title={
                        tripVan.runId === null
                            ? 'Put on a van'
                            : 'Change van run'
                    }
                    submitLabel={
                        tripVan.runId === null ? 'Put on van' : 'Save run'
                    }
                    transferIds={[]}
                    target={{
                        url: activityTrip.url(),
                        fields: {
                            facility_id: tripVan.facilityId,
                            date: tripVan.date,
                            starts_at: tripVan.startsAt,
                            ends_at: tripVan.endsAt,
                        },
                        description: `${tripVan.activity} · ${dayLabel(tripVan.date)} ${tripVan.startsAt}–${tripVan.endsAt} · ${tripVan.pax} pax`,
                    }}
                    jobWarning={jobWarningFor([
                        {
                            date: tripVan.date,
                            pickupTime: tripVan.leavesAt,
                            minutes: tripVan.minutes,
                        },
                    ])}
                    pax={tripVan.pax}
                    seatsOf={seatsOf}
                    vehicleOptions={vehiclePicks}
                    driverOptions={driverPicks}
                    initial={{
                        vehicleId: tripVan.vehicleId,
                        driverId: tripVan.driverId,
                        guideId: tripVan.guideId,
                        pickupTime: tripVan.leavesAt,
                    }}
                    onDone={() => setTripVan(null)}
                />
            )}

            <AlertDialog
                open={removeTrip !== null}
                onOpenChange={(open) => !open && setRemoveTrip(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Remove {removeTrip?.trip.activity}{' '}
                            {removeTrip?.trip.leavesAt} from{' '}
                            {removeTrip?.vehicleLabel ??
                                removeTrip?.driverName ??
                                'the van'}
                            ?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            The trip moves back to No van yet. The activity
                            bookings stay the same.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Keep</AlertDialogCancel>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={removing}
                            focusableWhenDisabled
                            onClick={() => {
                                if (removeTrip === null) {
                                    return;
                                }

                                router.put(
                                    activityTrip.url(),
                                    {
                                        facility_id: removeTrip.trip.facilityId,
                                        date: removeTrip.trip.date,
                                        starts_at: removeTrip.trip.startsAt,
                                        ends_at: removeTrip.trip.endsAt,
                                        transfer_vehicle_id: null,
                                        transfer_driver_id: null,
                                    },
                                    {
                                        preserveScroll: true,
                                        onStart: () => setRemoving(true),
                                        onFinish: () => {
                                            setRemoving(false);
                                            setRemoveTrip(null);
                                        },
                                    },
                                );
                            }}
                        >
                            {removing && <Spinner data-icon="inline-start" />}
                            Remove
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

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
                    date={editJob.date}
                    dateLabel={dayLabel(editJob.date)}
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
                            It leaves the Transfers page for{' '}
                            {dayLabel(deleteJob?.date ?? date)}.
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

TransfersIndex.layout = (props: Pick<Props, 'date' | 'to' | 'view'>) => ({
    breadcrumbs: withTabCrumb(
        [{ title: 'Transfers', href: index() }],
        transferTabs(props.date, props.to),
        props.view,
    ),
});
