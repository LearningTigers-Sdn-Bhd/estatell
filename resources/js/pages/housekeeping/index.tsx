import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Baby,
    Ban,
    BedDouble,
    BedSingle,
    ChevronDown,
    ChevronRight,
    CircleCheck,
    ClipboardCheck,
    MoonStar,
    MessageSquarePlus,
    Monitor,
    MoreHorizontal,
    NotebookPen,
    Pencil,
    Printer,
    Settings2,
    Star,
    StarOff,
    User,
    UserRound,
    Wrench,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { BulkActionBar } from '@/components/pms/bulk-action-bar';
import { DateText } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect, type EnumOption } from '@/components/pms/enum-select';
import { BulkRemarkDialog } from '@/components/pms/housekeeping/bulk-remark-dialog';
import {
    CleaningCell,
    CleaningTimesDialog,
} from '@/components/pms/housekeeping/cleaning-cell';
import { ScreenColumnsSheet } from '@/components/pms/housekeeping/screen-columns-sheet';
import { useScreenColumns } from '@/components/pms/housekeeping/use-screen-columns';
import type {
    ScreenColumn,
    ScreenColumnKey,
} from '@/components/pms/housekeeping/use-screen-columns';
import { PageHeader } from '@/components/pms/page-header';
import { ReportExportMenu } from '@/components/pms/reports/report-export-menu';
import { ReportLayoutSheet } from '@/components/pms/reports/report-layout-sheet';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { DormBeds } from '@/components/pms/housekeeping/dorm-beds';
import { bulk, index, pdf, spreadsheet } from '@/routes/housekeeping';
import {
    assignee,
    dnd,
    maintenance,
    priority,
    remark,
    status,
} from '@/routes/housekeeping/rooms';
import { index as roomBlocks } from '@/routes/front-desk/room-blocks';
import { cn } from '@/lib/utils';

type Room = App.Data.Housekeeping.HousekeepingRoomData;
type Staff = App.Data.Housekeeping.HousekeepingStaffData;
type Badge = App.Data.Shared.BadgeData;
type View = 'all' | 'group' | 'type';
type Movement = 'arrivals' | 'departures' | 'stayovers';
type SortKey =
    | 'room'
    | 'status'
    | 'assigned'
    | 'guest'
    | 'arrival'
    | 'departure';
type Sort = { key: SortKey; direction: 'asc' | 'desc' } | null;

type Props = {
    date: string;
    rooms: Room[];
    roomGroups: App.Data.Rooms.RoomGroupData[];
    statuses: Badge[];
    staff: Staff[];
    layout: App.Data.Reports.ReportLayoutData;
    orientationOptions: EnumOption[];
    canEditLayout: boolean;
    can: { update: boolean; inspect: boolean; block: boolean };
};

const OUT_OF_SERVICE = 'out_of_service';
const DUE_OUT: App.Enums.HousekeepingStay = 'due_out';
const CHECKED_OUT: App.Enums.HousekeepingStay = 'checked_out';

/** Icon colours that match the tone of the status badge the action produces. */
const toneText: Record<App.Enums.Tone, string> = {
    neutral: 'text-muted-foreground',
    info: 'text-info',
    success: 'text-success',
    warning: 'text-warning',
    danger: 'text-destructive',
};

function matchesMovement(room: Room, movement: Movement): boolean {
    switch (movement) {
        case 'arrivals':
            return room.arrivalTime !== null;
        case 'departures':
            return room.departureTime !== null;
        case 'stayovers':
            return room.isStayOver;
    }
}

/** A dorm's arrivals or departures today in words ("2 from 15:00", "1 left"); every bed's date is today. */
function DormMovement({ text }: { text: string | null }) {
    return text === null ? (
        <span className="text-muted-foreground">—</span>
    ) : (
        <span className="text-sm tabular-nums">{text}</span>
    );
}

/** No movement picked shows every room; otherwise a room shows when it matches any picked movement. */
function matchesMovements(room: Room, movements: Movement[]): boolean {
    return (
        movements.length === 0 ||
        movements.some((movement) => matchesMovement(room, movement))
    );
}

function sortValue(room: Room, key: SortKey): string | null {
    switch (key) {
        case 'room':
            return room.number;
        case 'status':
            return room.status.label;
        case 'assigned':
            return room.assignedName;
        case 'guest':
            return room.guest;
        case 'arrival':
            return room.arrivalDate === null
                ? null
                : `${room.arrivalDate} ${room.arrivalTime ?? ''}`;
        case 'departure':
            return room.departureDate === null
                ? null
                : `${room.departureDate} ${room.departureTime ?? ''}`;
    }
}

/** A header sort overrides the server's due order. Empty cells go last in both directions. */
function sortRooms(rooms: Room[], sort: Sort): Room[] {
    if (sort === null) {
        return rooms;
    }

    const sign = sort.direction === 'asc' ? 1 : -1;

    return [...rooms].sort((a, b) => {
        const left = sortValue(a, sort.key);
        const right = sortValue(b, sort.key);

        if (left === null || right === null) {
            return left === right ? 0 : left === null ? 1 : -1;
        }

        return (
            sign *
            left.localeCompare(right, undefined, {
                numeric: true,
                sensitivity: 'base',
            })
        );
    });
}

function SortHead({
    label,
    sortKey,
    sort,
    onSort,
}: {
    label: string;
    sortKey: SortKey;
    sort: Sort;
    onSort: (key: SortKey) => void;
}) {
    const active = sort?.key === sortKey ? sort.direction : null;
    const Icon =
        active === 'asc'
            ? ArrowUp
            : active === 'desc'
              ? ArrowDown
              : ArrowUpDown;

    return (
        <TableHead
            aria-sort={
                active === 'asc'
                    ? 'ascending'
                    : active === 'desc'
                      ? 'descending'
                      : undefined
            }
        >
            <button
                type="button"
                onClick={() => onSort(sortKey)}
                className="-ml-1 flex items-center gap-1 rounded px-1 hover:text-foreground"
            >
                {label}
                <Icon
                    aria-hidden="true"
                    className={
                        active === null
                            ? 'size-3.5 text-muted-foreground'
                            : 'size-3.5'
                    }
                />
            </button>
        </TableHead>
    );
}

function StayCell({
    date,
    time,
}: {
    date: string | null;
    time: string | null;
}) {
    if (date === null) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <span className="inline-flex items-baseline gap-1.5">
            <DateText date={date} />
            <span className="text-muted-foreground tabular-nums">{time}</span>
        </span>
    );
}

/**
 * The print layout with the screen columns applied: the print columns the board also has take the screen order (in
 * the places they hold now) and the screen on/off. Print-only columns stay where and as they are.
 */
function matchScreen(
    layout: App.Data.Reports.ReportLayoutData,
    screen: ScreenColumn[],
): App.Data.Reports.ReportLayoutData {
    const screenKeys: string[] = screen.map((column) => column.key);
    const shared = layout.columns.filter((column) =>
        screenKeys.includes(column.key),
    );
    const inScreenOrder = [...shared].sort(
        (a, b) => screenKeys.indexOf(a.key) - screenKeys.indexOf(b.key),
    );
    let next = 0;

    return {
        ...layout,
        columns: layout.columns.map((column) => {
            if (!screenKeys.includes(column.key)) {
                return column;
            }

            const placed = inScreenOrder[next++];

            return {
                ...placed,
                visible:
                    screen.find((item) => item.key === placed.key)?.visible ??
                    placed.visible,
            };
        }),
    };
}

export default function HousekeepingIndex({
    date,
    rooms,
    roomGroups,
    statuses,
    staff,
    layout,
    orientationOptions,
    canEditLayout,
    can,
}: Props) {
    const [view, setView] = useState<View>('group');
    const [statusFilter, setStatusFilter] = useState('');
    const [assignedFilter, setAssignedFilter] = useState('');
    const [movements, setMovements] = useState<Movement[]>([]);
    const [collapsed, setCollapsed] = useState<Set<string>>(new Set());
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [remarkOpen, setRemarkOpen] = useState(false);
    const [sort, setSort] = useState<Sort>(null);
    const [layoutDraft, setLayoutDraft] =
        useState<App.Data.Reports.ReportLayoutData | null>(null);
    const [screenColumns, setScreenColumns] = useScreenColumns();
    const [screenColumnsOpen, setScreenColumnsOpen] = useState(false);
    const visibleColumns = screenColumns
        .filter((column) => column.visible)
        .map((column) => column.key);

    function cycleSort(key: SortKey) {
        setSort((current) =>
            current?.key !== key
                ? { key, direction: 'asc' }
                : current.direction === 'asc'
                  ? { key, direction: 'desc' }
                  : null,
        );
    }

    const shown = useMemo(
        () =>
            sortRooms(rooms, sort).filter(
                (room) =>
                    (statusFilter === '' ||
                        room.status.value === statusFilter) &&
                    (assignedFilter === '' ||
                        (assignedFilter === 'none'
                            ? room.assignedTo === null
                            : String(room.assignedTo) === assignedFilter)) &&
                    matchesMovements(room, movements),
            ),
        [rooms, sort, statusFilter, assignedFilter, movements],
    );

    const selectableIds = useMemo(
        () =>
            new Set(
                shown
                    .filter((room) => room.status.value !== OUT_OF_SERVICE)
                    .map((room) => room.id),
            ),
        [shown],
    );
    const selectedIds = useMemo(
        () => [...selected].filter((id) => selectableIds.has(id)),
        [selected, selectableIds],
    );

    /** What the PDF and the spreadsheet receive: the ticked rooms, or every room the filters show. */
    const exportDates = useMemo(() => ({ date }), [date]);
    const exportSort =
        sort === null
            ? 'due'
            : `${sort.direction === 'desc' ? '-' : ''}${sort.key}`;
    const exportRowKeys = (
        selectedIds.length > 0 ? selectedIds : shown.map((room) => room.id)
    ).map(String);

    const groups = useMemo(() => {
        if (view === 'all') {
            return [{ key: 'all', name: null, rooms: shown }];
        }

        const keyOf = (room: Room) =>
            view === 'group'
                ? `g${room.roomGroupId ?? 0}`
                : `t${room.roomTypeId}`;
        const nameOf = (room: Room) =>
            view === 'group'
                ? (room.roomGroupName ?? 'No room group')
                : room.roomTypeName;
        const order =
            view === 'group'
                ? new Map(
                      roomGroups.map((group, position) => [
                          `g${group.id}`,
                          position,
                      ]),
                  )
                : new Map<string, number>();
        const byKey = new Map<
            string,
            { key: string; name: string; rooms: Room[] }
        >();

        for (const room of shown) {
            const key = keyOf(room);
            const entry = byKey.get(key) ?? {
                key,
                name: nameOf(room),
                rooms: [],
            };
            entry.rooms.push(room);
            byKey.set(key, entry);
        }

        return [...byKey.values()].sort(
            (a, b) => (order.get(a.key) ?? 999) - (order.get(b.key) ?? 999),
        );
    }, [shown, view, roomGroups]);

    const statusOptions = [
        ...statuses.map((item) => ({ value: item.value, label: item.label })),
        { value: OUT_OF_SERVICE, label: 'Blocked' },
    ];
    const staffOptions = [
        { value: 'none', label: 'Unassigned' },
        ...staff.map((member) => ({
            value: String(member.id),
            label: member.name,
        })),
    ];

    function send(room: Room, value: string, badge: Badge) {
        router
            .optimistic<{ rooms: Room[] }>((props) => ({
                rooms: props.rooms.map((item) =>
                    item.id === room.id
                        ? {
                              ...item,
                              status: badge,
                              moves: [],
                              reason: value === 'dirty' ? item.reason : null,
                          }
                        : item,
                ),
            }))
            .put(
                status.url({ room: room.id }),
                { status: value },
                { preserveScroll: true },
            );
    }

    function assign(room: Room, value: string) {
        const next = value === '' || value === 'none' ? null : Number(value);
        const member = staff.find((item) => item.id === next);

        router
            .optimistic<{ rooms: Room[] }>((props) => ({
                rooms: props.rooms.map((item) =>
                    item.id === room.id
                        ? {
                              ...item,
                              assignedTo: next,
                              assignedName: member?.name ?? null,
                          }
                        : item,
                ),
            }))
            .put(
                assignee.url({ room: room.id }),
                { assigned_to: next },
                { preserveScroll: true },
            );
    }

    function togglePriority(room: Room) {
        router
            .optimistic<{ rooms: Room[] }>((props) => ({
                rooms: props.rooms.map((item) =>
                    item.id === room.id
                        ? { ...item, isPriority: !room.isPriority }
                        : item,
                ),
            }))
            .put(
                priority.url({ room: room.id }),
                { priority: !room.isPriority, note: null },
                { preserveScroll: true },
            );
    }

    function toggleDnd(room: Room) {
        router
            .optimistic<{ rooms: Room[] }>((props) => ({
                rooms: props.rooms.map((item) =>
                    item.id === room.id
                        ? { ...item, doNotDisturb: !room.doNotDisturb }
                        : item,
                ),
            }))
            .put(
                dnd.url({ room: room.id }),
                { dnd: !room.doNotDisturb },
                { preserveScroll: true },
            );
    }

    function saveRemark(room: Room, value: string) {
        const next = value.trim() === '' ? null : value.trim();

        if (next === room.remark) {
            return;
        }

        router
            .optimistic<{ rooms: Room[] }>((props) => ({
                rooms: props.rooms.map((item) =>
                    item.id === room.id ? { ...item, remark: next } : item,
                ),
            }))
            .put(
                remark.url({ room: room.id }),
                { remark: next },
                { preserveScroll: true },
            );
    }

    function setMaintenance(room: Room, needsMaintenance: boolean) {
        router
            .optimistic<{ rooms: Room[] }>((props) => ({
                rooms: props.rooms.map((item) =>
                    item.id === room.id
                        ? {
                              ...item,
                              needsMaintenance,
                              canDismissMaintenance:
                                  needsMaintenance && can.block,
                          }
                        : item,
                ),
            }))
            .put(
                maintenance.url({ room: room.id }),
                { needs_maintenance: needsMaintenance },
                { preserveScroll: true },
            );
    }

    function toggleRooms(ids: number[], on: boolean) {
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
    }

    function runBulk(action: string, extra: Record<string, unknown> = {}) {
        router.post(
            bulk.url(),
            { room_ids: selectedIds, action, ...extra },
            {
                preserveScroll: true,
                onSuccess: () => setSelected(new Set()),
            },
        );
    }

    function toggleGroup(key: string) {
        setCollapsed((current) => {
            const next = new Set(current);

            if (!next.delete(key)) {
                next.add(key);
            }

            return next;
        });
    }

    const dirtyBadge = statuses.find((item) => item.value === 'dirty');
    const statusIconClass = (value: string) => {
        const tone = statuses.find((item) => item.value === value)?.tone;

        return tone ? toneText[tone] : undefined;
    };

    return (
        <>
            <Head title="Housekeeping" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Housekeeping"
                    description={
                        <>
                            {rooms.length} rooms on <DateText date={date} />
                        </>
                    }
                    actions={
                        rooms.length === 0 ? undefined : (
                            <>
                                <DropdownMenu>
                                    <DropdownMenuTrigger
                                        render={
                                            <Button
                                                type="button"
                                                variant="outline"
                                            />
                                        }
                                    >
                                        <Settings2 data-icon="inline-start" />
                                        Columns
                                        <ChevronDown data-icon="inline-end" />
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="min-w-56"
                                    >
                                        <DropdownMenuItem
                                            onClick={() =>
                                                setScreenColumnsOpen(true)
                                            }
                                        >
                                            <Monitor />
                                            Screen columns…
                                        </DropdownMenuItem>
                                        {canEditLayout && (
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    setLayoutDraft(layout)
                                                }
                                            >
                                                <Printer />
                                                Print & export columns…
                                            </DropdownMenuItem>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                                <ReportExportMenu
                                    report="housekeeping-tasks"
                                    dates={exportDates}
                                    sort={exportSort}
                                    rowKeys={exportRowKeys}
                                    pdfUrl={pdf.url()}
                                    spreadsheetUrl={spreadsheet.url()}
                                />
                            </>
                        )
                    }
                />

                {rooms.length === 0 ? (
                    <EmptyState
                        icon={BedDouble}
                        title="No rooms yet"
                        description="Add rooms in Settings and they appear here."
                    />
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-2">
                            <ToggleGroup
                                variant="outline"
                                spacing={0}
                                value={[view]}
                                onValueChange={(value) =>
                                    value[0] && setView(value[0] as View)
                                }
                                aria-label="View"
                            >
                                <ToggleGroupItem value="all">
                                    All
                                </ToggleGroupItem>
                                <ToggleGroupItem value="group">
                                    By room group
                                </ToggleGroupItem>
                                <ToggleGroupItem value="type">
                                    By room type
                                </ToggleGroupItem>
                            </ToggleGroup>
                            <EnumSelect
                                options={statusOptions}
                                allLabel="All statuses"
                                value={statusFilter}
                                onValueChange={setStatusFilter}
                                aria-label="Status"
                            />
                            {can.update && (
                                <SearchableSelect
                                    options={staffOptions}
                                    placeholder="Anyone"
                                    value={assignedFilter}
                                    onValueChange={setAssignedFilter}
                                    aria-label="Assigned to"
                                    className="w-48"
                                />
                            )}
                            <ToggleGroup
                                multiple
                                variant="outline"
                                spacing={0}
                                value={movements}
                                onValueChange={(value) =>
                                    setMovements(value as Movement[])
                                }
                                aria-label="Movement today"
                            >
                                <ToggleGroupItem value="arrivals">
                                    Arrivals
                                </ToggleGroupItem>
                                <ToggleGroupItem value="departures">
                                    Departures
                                </ToggleGroupItem>
                                <ToggleGroupItem value="stayovers">
                                    Stay-overs
                                </ToggleGroupItem>
                            </ToggleGroup>
                        </div>

                        {shown.length === 0 ? (
                            <EmptyState
                                title="No rooms match"
                                description="Change the filters to see more rooms."
                            />
                        ) : (
                            <div className="overflow-auto rounded-lg border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            {can.update && (
                                                <TableHead className="w-10">
                                                    <Checkbox
                                                        aria-label="Select all rooms"
                                                        checked={
                                                            selectableIds.size >
                                                                0 &&
                                                            selectedIds.length ===
                                                                selectableIds.size
                                                        }
                                                        indeterminate={
                                                            selectedIds.length >
                                                                0 &&
                                                            selectedIds.length <
                                                                selectableIds.size
                                                        }
                                                        onCheckedChange={(on) =>
                                                            toggleRooms(
                                                                [
                                                                    ...selectableIds,
                                                                ],
                                                                on,
                                                            )
                                                        }
                                                    />
                                                </TableHead>
                                            )}
                                            {visibleColumns.map((key) => (
                                                <Fragment key={key}>
                                                    {
                                                        {
                                                            room: (
                                                                <SortHead
                                                                    label="Room"
                                                                    sortKey="room"
                                                                    sort={sort}
                                                                    onSort={
                                                                        cycleSort
                                                                    }
                                                                />
                                                            ),
                                                            status: (
                                                                <SortHead
                                                                    label="Status"
                                                                    sortKey="status"
                                                                    sort={sort}
                                                                    onSort={
                                                                        cycleSort
                                                                    }
                                                                />
                                                            ),
                                                            guest: (
                                                                <SortHead
                                                                    label="Guest"
                                                                    sortKey="guest"
                                                                    sort={sort}
                                                                    onSort={
                                                                        cycleSort
                                                                    }
                                                                />
                                                            ),
                                                            stay: (
                                                                <TableHead>
                                                                    Reservation
                                                                    Status
                                                                </TableHead>
                                                            ),
                                                            pax: (
                                                                <TableHead>
                                                                    Pax
                                                                </TableHead>
                                                            ),
                                                            arrival: (
                                                                <SortHead
                                                                    label="Arrival"
                                                                    sortKey="arrival"
                                                                    sort={sort}
                                                                    onSort={
                                                                        cycleSort
                                                                    }
                                                                />
                                                            ),
                                                            departure: (
                                                                <SortHead
                                                                    label="Departure"
                                                                    sortKey="departure"
                                                                    sort={sort}
                                                                    onSort={
                                                                        cycleSort
                                                                    }
                                                                />
                                                            ),
                                                            assigned: (
                                                                <SortHead
                                                                    label="Housekeeper"
                                                                    sortKey="assigned"
                                                                    sort={sort}
                                                                    onSort={
                                                                        cycleSort
                                                                    }
                                                                />
                                                            ),
                                                            remarks: (
                                                                <TableHead>
                                                                    Notes
                                                                </TableHead>
                                                            ),
                                                        }[key]
                                                    }
                                                </Fragment>
                                            ))}
                                            <TableHead className="w-10">
                                                <span className="sr-only">
                                                    Row actions
                                                </span>
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {groups.map((group) => (
                                            <GroupRows
                                                key={group.key}
                                                name={group.name}
                                                groupKey={group.key}
                                                rooms={group.rooms}
                                                collapsed={collapsed.has(
                                                    group.key,
                                                )}
                                                onToggle={toggleGroup}
                                                dirtyLabel={dirtyBadge?.label}
                                                can={can}
                                                staffOptions={staffOptions}
                                                columns={visibleColumns}
                                                onMove={(room, move) =>
                                                    send(room, move.value, move)
                                                }
                                                onAssign={assign}
                                                onPriority={togglePriority}
                                                onDnd={toggleDnd}
                                                selected={selected}
                                                onSelect={toggleRooms}
                                                onRemark={saveRemark}
                                                onMaintenance={setMaintenance}
                                            />
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </>
                )}

                <BulkActionBar
                    count={selectedIds.length}
                    onClear={() => setSelected(new Set())}
                >
                    <DropdownMenu>
                        <DropdownMenuTrigger
                            render={<Button type="button" variant="outline" />}
                        >
                            <UserRound data-icon="inline-start" />
                            Assign to
                            <ChevronDown data-icon="inline-end" />
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="min-w-48">
                            {staff.map((member) => (
                                <DropdownMenuItem
                                    key={member.id}
                                    onClick={() =>
                                        runBulk('assign', {
                                            assigned_to: member.id,
                                        })
                                    }
                                >
                                    {member.name}
                                </DropdownMenuItem>
                            ))}
                            {staff.length > 0 && <DropdownMenuSeparator />}
                            <DropdownMenuItem
                                onClick={() =>
                                    runBulk('assign', { assigned_to: null })
                                }
                            >
                                Unassign
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => runBulk('mark_clean')}
                    >
                        <CircleCheck
                            data-icon="inline-start"
                            className={statusIconClass('clean')}
                        />
                        Mark clean
                    </Button>
                    {can.inspect && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => runBulk('mark_inspected')}
                        >
                            <ClipboardCheck
                                data-icon="inline-start"
                                className={statusIconClass('inspected')}
                            />
                            Mark inspected
                        </Button>
                    )}
                    <DropdownMenu>
                        <DropdownMenuTrigger
                            render={<Button type="button" variant="outline" />}
                        >
                            More
                            <ChevronDown data-icon="inline-end" />
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="min-w-56">
                            <DropdownMenuItem
                                onClick={() => runBulk('set_priority')}
                            >
                                <Star />
                                Set priority
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onClick={() => runBulk('clear_priority')}
                            >
                                <StarOff />
                                Clear priority
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onClick={() => runBulk('needs_maintenance')}
                            >
                                <Wrench />
                                Needs maintenance
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                onClick={() => setRemarkOpen(true)}
                            >
                                <MessageSquarePlus />
                                Add remark…
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                    <ReportExportMenu
                        report="housekeeping-tasks"
                        dates={exportDates}
                        sort={exportSort}
                        rowKeys={exportRowKeys}
                        pdfUrl={pdf.url()}
                        spreadsheetUrl={spreadsheet.url()}
                        side="top"
                    />
                </BulkActionBar>
            </div>

            {canEditLayout && layoutDraft && (
                <ReportLayoutSheet
                    open
                    onOpenChange={(next) => {
                        if (!next) {
                            setLayoutDraft(null);
                        }
                    }}
                    report="housekeeping-tasks"
                    reportLabel="Housekeeping tasks"
                    saved={layout}
                    draft={layoutDraft}
                    onDraftChange={setLayoutDraft}
                    orientations={orientationOptions}
                    dates={exportDates}
                    onDone={() => setLayoutDraft(null)}
                    footerActions={
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                setLayoutDraft(
                                    matchScreen(layoutDraft, screenColumns),
                                )
                            }
                        >
                            <Monitor data-icon="inline-start" />
                            Match screen
                        </Button>
                    }
                />
            )}

            <ScreenColumnsSheet
                open={screenColumnsOpen}
                onOpenChange={setScreenColumnsOpen}
                columns={screenColumns}
                onChange={setScreenColumns}
            />

            <BulkRemarkDialog
                open={remarkOpen}
                onOpenChange={setRemarkOpen}
                roomIds={selectedIds}
                onDone={() => setSelected(new Set())}
            />
        </>
    );
}

function GroupRows({
    name,
    groupKey,
    rooms,
    collapsed,
    onToggle,
    dirtyLabel,
    can,
    staffOptions,
    columns,
    onMove,
    onAssign,
    onPriority,
    onDnd,
    selected,
    onSelect,
    onRemark,
    onMaintenance,
}: {
    name: string | null;
    groupKey: string;
    rooms: Room[];
    collapsed: boolean;
    onToggle: (key: string) => void;
    dirtyLabel?: string;
    can: Props['can'];
    staffOptions: { value: string; label: string }[];
    columns: ScreenColumnKey[];
    onMove: (room: Room, move: Badge) => void;
    onAssign: (room: Room, value: string) => void;
    onPriority: (room: Room) => void;
    onDnd: (room: Room) => void;
    selected: Set<number>;
    onSelect: (ids: number[], on: boolean) => void;
    onRemark: (room: Room, value: string) => void;
    onMaintenance: (room: Room, needsMaintenance: boolean) => void;
}) {
    const [editingTimes, setEditingTimes] = useState<Room | null>(null);
    const housekeepers = staffOptions.filter(
        (option) => option.value !== 'none',
    );
    const dirty = rooms.filter((room) => room.status.value === 'dirty').length;
    const selectableIds = rooms
        .filter((room) => room.status.value !== OUT_OF_SERVICE)
        .map((room) => room.id);
    const pickedInGroup = selectableIds.filter((id) => selected.has(id)).length;

    return (
        <>
            {name !== null && (
                <TableRow className="bg-muted/50 hover:bg-muted/50">
                    <TableCell colSpan={columns.length + 2}>
                        <div className="flex items-center gap-3">
                            {can.update && (
                                <Checkbox
                                    aria-label={`Select all rooms in ${name}`}
                                    disabled={selectableIds.length === 0}
                                    checked={
                                        selectableIds.length > 0 &&
                                        pickedInGroup === selectableIds.length
                                    }
                                    indeterminate={
                                        pickedInGroup > 0 &&
                                        pickedInGroup < selectableIds.length
                                    }
                                    onCheckedChange={(on) =>
                                        onSelect(selectableIds, on)
                                    }
                                />
                            )}
                            <button
                                type="button"
                                className="flex flex-1 items-center gap-2 text-left font-medium"
                                aria-expanded={!collapsed}
                                onClick={() => onToggle(groupKey)}
                            >
                                {collapsed ? <ChevronRight /> : <ChevronDown />}
                                {name}
                                <span className="text-sm font-normal text-muted-foreground">
                                    {rooms.length} rooms
                                    {dirtyLabel
                                        ? `, ${dirty} ${dirtyLabel.toLowerCase()}`
                                        : ''}
                                </span>
                            </button>
                        </div>
                    </TableCell>
                </TableRow>
            )}
            {!collapsed &&
                rooms.map((room) => {
                    const cells: Record<ScreenColumnKey, ReactNode> = {
                        room: (
                            <TableCell className="font-medium tabular-nums">
                                <span className="inline-flex items-center gap-1.5">
                                    {room.number}
                                    {room.isPriority && (
                                        <Star
                                            role="img"
                                            aria-label="Priority"
                                            className="size-3.5 fill-current text-warning"
                                        />
                                    )}
                                </span>
                                <div className="text-xs font-normal text-muted-foreground">
                                    {room.roomTypeName}
                                </div>
                            </TableCell>
                        ),
                        status: (
                            <TableCell>
                                {room.moves.length > 0 ? (
                                    <DropdownMenu>
                                        <DropdownMenuTrigger
                                            render={
                                                <button
                                                    type="button"
                                                    className="inline-flex items-center gap-1 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                    aria-label={`Change status of room ${room.number}, now ${room.status.label}`}
                                                />
                                            }
                                        >
                                            <StatusBadge
                                                status={room.status}
                                                size="lg"
                                            />
                                            <ChevronDown
                                                aria-hidden
                                                className="size-3.5 text-muted-foreground"
                                            />
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="start">
                                            {room.moves.map((move) => (
                                                <DropdownMenuItem
                                                    key={move.value}
                                                    aria-label={`Change to ${move.label}`}
                                                    onClick={() =>
                                                        onMove(room, move)
                                                    }
                                                >
                                                    <StatusBadge
                                                        status={move}
                                                        size="lg"
                                                    />
                                                </DropdownMenuItem>
                                            ))}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                ) : (
                                    <StatusBadge
                                        status={room.status}
                                        size="lg"
                                    />
                                )}
                                {room.beds.length > 0 && (
                                    <div>
                                        <DormBeds room={room} />
                                    </div>
                                )}
                                {room.outOfService && (
                                    <div className="mt-1 text-xs text-muted-foreground">
                                        {room.outOfService.reasonLabel} until{' '}
                                        <DateText
                                            date={room.outOfService.endsOn}
                                        />
                                    </div>
                                )}
                                {(room.needsMaintenance ||
                                    room.bedBlocks.length > 0) && (
                                    <div className="mt-1.5 flex flex-wrap gap-1.5">
                                        {room.needsMaintenance && (
                                            <StatusBadge
                                                status={{
                                                    value: 'needs_maintenance',
                                                    label: 'Needs maintenance',
                                                    tone: 'warning',
                                                }}
                                                icon={Wrench}
                                            />
                                        )}
                                        {room.bedBlocks.map((block) => (
                                            <span
                                                key={block.bedLabel}
                                                title={`${block.reasonLabel} until ${block.endsOn}`}
                                            >
                                                <StatusBadge
                                                    status={{
                                                        value: 'bed_blocked',
                                                        label: `Bed ${block.bedLabel} blocked`,
                                                        tone: 'neutral',
                                                    }}
                                                    icon={BedSingle}
                                                />
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </TableCell>
                        ),
                        guest: (
                            <TableCell>
                                {room.dorm ? (
                                    <span className="text-sm tabular-nums">
                                        {room.dorm.occupancy}
                                    </span>
                                ) : (
                                    (room.guest ?? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    ))
                                )}
                            </TableCell>
                        ),
                        stay: (
                            <TableCell>
                                {room.dorm ? (
                                    room.dorm.movements.length > 0 ? (
                                        <div className="flex flex-wrap gap-1">
                                            {room.dorm.movements.map(
                                                (movement) => (
                                                    <StatusBadge
                                                        key={movement.value}
                                                        status={movement}
                                                    />
                                                ),
                                            )}
                                        </div>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    )
                                ) : room.stay ? (
                                    <StatusBadge status={room.stay} />
                                ) : (
                                    <span className="text-muted-foreground">
                                        —
                                    </span>
                                )}
                            </TableCell>
                        ),
                        pax: (
                            <TableCell>
                                {room.adults === null ? (
                                    <span className="text-muted-foreground">
                                        —
                                    </span>
                                ) : (
                                    <span
                                        className={cn(
                                            'flex items-center gap-3 text-sm tabular-nums',
                                            room.stay?.value === CHECKED_OUT &&
                                                'text-muted-foreground',
                                        )}
                                    >
                                        <span
                                            className="flex items-center gap-1"
                                            aria-label={`${room.adults} adults`}
                                        >
                                            <User
                                                aria-hidden
                                                className="size-4"
                                            />
                                            {room.adults}
                                        </span>
                                        <span
                                            className="flex items-center gap-1"
                                            aria-label={`${room.children ?? 0} children`}
                                        >
                                            <Baby
                                                aria-hidden
                                                className="size-4"
                                            />
                                            {room.children ?? 0}
                                        </span>
                                    </span>
                                )}
                            </TableCell>
                        ),
                        arrival: (
                            <TableCell>
                                {room.dorm ? (
                                    <DormMovement text={room.dorm.arrivals} />
                                ) : (
                                    <StayCell
                                        date={room.arrivalDate}
                                        time={room.arrivalTime}
                                    />
                                )}
                            </TableCell>
                        ),
                        departure: (
                            <TableCell>
                                {room.dorm ? (
                                    <DormMovement text={room.dorm.departures} />
                                ) : (
                                    <StayCell
                                        date={room.departureDate}
                                        time={room.departureTime}
                                    />
                                )}
                            </TableCell>
                        ),
                        assigned: (
                            <TableCell>
                                <CleaningCell
                                    state={room.cleaning}
                                    staffOptions={housekeepers}
                                    editInMenu
                                    allowRestart={room.status.value === 'dirty'}
                                    startWarning={
                                        room.stay?.value === DUE_OUT
                                            ? "Guest hasn't checked out"
                                            : undefined
                                    }
                                    assignSlot={
                                        can.update ? (
                                            <SearchableSelect
                                                options={staffOptions}
                                                clearable={false}
                                                value={
                                                    room.assignedTo === null
                                                        ? 'none'
                                                        : String(
                                                              room.assignedTo,
                                                          )
                                                }
                                                onValueChange={(value) =>
                                                    onAssign(room, value)
                                                }
                                                aria-label={`Assign room ${room.number}`}
                                            />
                                        ) : (
                                            <span
                                                className={cn(
                                                    'text-sm',
                                                    room.assignedName ===
                                                        null &&
                                                        'text-muted-foreground',
                                                )}
                                            >
                                                {room.assignedName ??
                                                    'Unassigned'}
                                            </span>
                                        )
                                    }
                                />
                            </TableCell>
                        ),
                        remarks: (
                            <TableCell>
                                <div className="flex flex-col gap-1 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        {room.isPriority && (
                                            <span className="inline-flex items-center gap-1 text-warning">
                                                <Star
                                                    aria-hidden
                                                    className="size-3.5"
                                                />
                                                Priority
                                            </span>
                                        )}
                                        {room.doNotDisturb && (
                                            <span className="inline-flex items-center gap-1">
                                                <MoonStar
                                                    aria-hidden
                                                    className="size-3.5"
                                                />
                                                Do not disturb
                                            </span>
                                        )}
                                    </div>
                                    {can.update ? (
                                        <Input
                                            key={`${room.id}:${room.remark ?? ''}`}
                                            defaultValue={room.remark ?? ''}
                                            maxLength={500}
                                            placeholder="Add remark…"
                                            aria-label={`Remark for room ${room.number}`}
                                            onBlur={(event) =>
                                                onRemark(
                                                    room,
                                                    event.target.value,
                                                )
                                            }
                                            onKeyDown={(event) => {
                                                if (event.key === 'Enter') {
                                                    event.currentTarget.blur();
                                                }

                                                if (event.key === 'Escape') {
                                                    event.currentTarget.value =
                                                        room.remark ?? '';
                                                    event.currentTarget.blur();
                                                }
                                            }}
                                        />
                                    ) : (
                                        room.remark && (
                                            <span>{room.remark}</span>
                                        )
                                    )}
                                    {room.guestRemark && (
                                        <span className="inline-flex items-start gap-1 text-muted-foreground">
                                            <NotebookPen
                                                aria-hidden
                                                className="mt-0.5 size-3.5 shrink-0"
                                            />
                                            <span>
                                                <span className="sr-only">
                                                    From the booking:{' '}
                                                </span>
                                                {room.guestRemark}
                                            </span>
                                        </span>
                                    )}
                                    {room.outOfService?.notes && (
                                        <span className="text-muted-foreground">
                                            {room.outOfService.notes}
                                        </span>
                                    )}
                                </div>
                            </TableCell>
                        ),
                    };

                    return (
                        <TableRow
                            key={room.id}
                            className={
                                room.isPriority
                                    ? 'bg-warning/10 hover:bg-warning/15'
                                    : undefined
                            }
                        >
                            {can.update && (
                                <TableCell>
                                    {room.status.value !== OUT_OF_SERVICE && (
                                        <Checkbox
                                            aria-label={`Select room ${room.number}`}
                                            checked={selected.has(room.id)}
                                            onCheckedChange={(on) =>
                                                onSelect([room.id], on)
                                            }
                                        />
                                    )}
                                </TableCell>
                            )}
                            {columns.map((key) => (
                                <Fragment key={key}>{cells[key]}</Fragment>
                            ))}
                            <TableCell>
                                {(can.update ||
                                    can.block ||
                                    room.cleaning.canEdit) && (
                                    <DropdownMenu>
                                        <DropdownMenuTrigger
                                            render={
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Actions for room ${room.number}`}
                                                />
                                            }
                                        >
                                            <MoreHorizontal />
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent
                                            align="end"
                                            className="min-w-56"
                                        >
                                            {can.update && (
                                                <>
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            onPriority(room)
                                                        }
                                                    >
                                                        {room.isPriority ? (
                                                            <StarOff />
                                                        ) : (
                                                            <Star />
                                                        )}
                                                        {room.isPriority
                                                            ? 'Clear priority'
                                                            : 'Set priority'}
                                                    </DropdownMenuItem>
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            onDnd(room)
                                                        }
                                                    >
                                                        <MoonStar />
                                                        {room.doNotDisturb
                                                            ? 'Clear do not disturb'
                                                            : 'Do not disturb today'}
                                                    </DropdownMenuItem>
                                                    {!room.needsMaintenance && (
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                onMaintenance(
                                                                    room,
                                                                    true,
                                                                )
                                                            }
                                                        >
                                                            <Wrench />
                                                            Needs maintenance
                                                        </DropdownMenuItem>
                                                    )}
                                                </>
                                            )}
                                            {room.cleaning.canEdit && (
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        setEditingTimes(room)
                                                    }
                                                >
                                                    <Pencil />
                                                    Correct cleaning times
                                                </DropdownMenuItem>
                                            )}
                                            {room.canDismissMaintenance && (
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        onMaintenance(
                                                            room,
                                                            false,
                                                        )
                                                    }
                                                >
                                                    <CircleCheck />
                                                    Maintenance fixed
                                                </DropdownMenuItem>
                                            )}
                                            {can.block && (
                                                <>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuItem
                                                        render={
                                                            <Link
                                                                href={roomBlocks()}
                                                            />
                                                        }
                                                    >
                                                        <Ban />
                                                        Block room…
                                                    </DropdownMenuItem>
                                                </>
                                            )}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                )}
                            </TableCell>
                        </TableRow>
                    );
                })}
            {editingTimes && (
                <CleaningTimesDialog
                    state={editingTimes.cleaning}
                    staffOptions={housekeepers}
                    onClose={() => setEditingTimes(null)}
                />
            )}
        </>
    );
}

HousekeepingIndex.layout = {
    breadcrumbs: [{ title: 'Housekeeping', href: index() }],
};
