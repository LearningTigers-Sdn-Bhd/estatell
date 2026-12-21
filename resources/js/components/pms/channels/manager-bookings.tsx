import { Form, Link, router } from '@inertiajs/react';
import { CalendarRange, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { fullTime, shortTime } from '@/components/pms/channels/manager-time';
import { OtaLogo, OtaName } from '@/components/pms/channels/ota-logo';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { DateRangePicker } from '@/components/pms/date-range-picker';
import { DateText, formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import { toPaginationData } from '@/components/pms/pagination-footer';
import { StatusBadge } from '@/components/pms/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { retry } from '@/routes/admin/properties/channels/revisions';

type Row = App.Data.Channels.Dashboard.BookingRowData;

export type ManagerBookingsProps = {
    bookings: Illuminate.LengthAwarePaginator<number, Row>;
    channels: EnumOption[];
    /** Which date the date filter reads: Arrival or Booked. */
    dates: EnumOption[];
    filters: {
        search: string;
        status: string;
        channel: string;
        date: string;
        from: string;
        to: string;
    };
};

type Filters = ManagerBookingsProps['filters'];

/** Whether any filter narrows the list. The date kind alone does not. */
export function isFiltered(filters: Filters): boolean {
    return [
        filters.search,
        filters.status,
        filters.channel,
        filters.from,
        filters.to,
    ].some((value) => value !== '');
}

/** The date filter: which date (Arrival or Booked), then the days. */
export function BookingDateFilter({
    dates,
    filters,
    visit,
}: {
    dates: EnumOption[];
    filters: Filters;
    visit: (changes: Partial<Filters>) => void;
}) {
    return (
        <>
            <EnumSelect
                options={dates}
                value={filters.date}
                onValueChange={(date) => visit({ date })}
                aria-label="Date"
                className="w-32"
            />
            <DateRangePicker
                from={filters.from}
                to={filters.to}
                onChange={(from, to) => visit({ from, to })}
                onClear={() => visit({ from: '', to: '' })}
                clearLabel="All dates"
                placeholder="All dates"
                weekStartsOn={1}
                className="w-auto"
            />
        </>
    );
}

const column = dataTableColumns<Row>();

/** An amount with its currency, as "MYR 98.28". */
export function money(row: Pick<Row, 'amount' | 'currency'>): string {
    return row.amount === null
        ? '—'
        : `${row.currency ?? ''} ${Number(row.amount).toLocaleString('en-GB', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`.trim();
}

/** The OTA bookings with filters and a side panel. `admin` adds the property, Not saved and Retry. */
export function ManagerBookings({
    bookings,
    channels,
    dates,
    filters,
    admin = false,
    showProperty = false,
}: ManagerBookingsProps & { admin?: boolean; showProperty?: boolean }) {
    const [open, setOpen] = useState<Row | null>(null);

    const visit = (changes: Partial<ManagerBookingsProps['filters']>) => {
        const url = new URL(window.location.href);

        for (const [key, value] of Object.entries({ ...filters, ...changes })) {
            if (value) {
                url.searchParams.set(key, value);
            } else {
                url.searchParams.delete(key);
            }
        }

        url.searchParams.delete('page');
        router.get(
            `${url.pathname}${url.search}`,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const columns = [
        column.accessor('status', {
            header: 'Status',
            enableSorting: false,
            cell: (info) => <StatusBadge status={info.getValue()} />,
        }),
        ...(showProperty
            ? [
                  column.accessor('propertyName', {
                      header: 'Property',
                      enableSorting: false,
                  }),
              ]
            : []),
        column.accessor('channel', {
            header: 'Channel',
            enableSorting: false,
            cell: (info) => (
                <span className="flex flex-col gap-0.5">
                    <OtaName name={info.getValue()} />
                    <span className="text-xs text-muted-foreground tabular-nums">
                        {info.row.original.bookingCode}
                    </span>
                </span>
            ),
        }),
        column.accessor('guest', {
            header: 'Guest',
            enableSorting: false,
            cell: (info) => info.getValue() ?? '—',
        }),
        column.accessor('arrival', {
            header: 'Stay',
            enableSorting: false,
            cell: (info) => (
                <span className="flex flex-col gap-0.5">
                    <span className="tabular-nums">
                        {info.row.original.arrival
                            ? formatDate(info.row.original.arrival)
                            : '—'}
                        {info.row.original.departure &&
                            ` – ${formatDate(info.row.original.departure)}`}
                    </span>
                    <span className="text-xs whitespace-nowrap text-muted-foreground tabular-nums">
                        Booked on: {fullTime(info.row.original.bookedAt)}
                    </span>
                </span>
            ),
        }),
        column.accessor('reservationReference', {
            header: 'Reservation',
            enableSorting: false,
            cell: (info) => (
                <span className="tabular-nums">{info.getValue() ?? '—'}</span>
            ),
        }),
        column.accessor('amount', {
            header: 'Total',
            enableSorting: false,
            cell: (info) => (
                <span className="tabular-nums">{money(info.row.original)}</span>
            ),
        }),
    ];

    return (
        <>
            <FilterBar
                search={filters.search}
                onSearchChange={(search) => visit({ search })}
                searchPlaceholder="Search booking no., guest or reservation"
            >
                <EnumSelect
                    options={[
                        { value: 'new', label: 'New' },
                        { value: 'modified', label: 'Modified' },
                        { value: 'cancelled', label: 'Cancelled' },
                        ...(admin
                            ? [{ value: 'not_saved', label: 'Not saved' }]
                            : []),
                    ]}
                    value={filters.status}
                    onValueChange={(status) => visit({ status })}
                    allLabel="All statuses"
                    aria-label="Status"
                    className="w-40"
                />
                <EnumSelect
                    options={channels.map((option) => ({
                        ...option,
                        icon: <OtaLogo name={option.label} />,
                    }))}
                    value={filters.channel}
                    onValueChange={(channel) => visit({ channel })}
                    allLabel="All channels"
                    aria-label="Channel"
                    className="w-44"
                />
                <BookingDateFilter
                    dates={dates}
                    filters={filters}
                    visit={visit}
                />
            </FilterBar>

            <DataTable
                columns={columns}
                data={bookings.data}
                getRowId={(row) => String(row.id)}
                sort=""
                onSortChange={() => {}}
                onRowClick={setOpen}
                columnAlign={{ amount: 'right' }}
                pagination={toPaginationData(bookings.meta)}
                empty={
                    <EmptyState
                        icon={CalendarRange}
                        title={
                            isFiltered(filters)
                                ? 'No bookings match these filters'
                                : 'No channel bookings yet'
                        }
                    />
                }
            />

            <Sheet
                open={open !== null}
                onOpenChange={(next) => !next && setOpen(null)}
            >
                <SheetContent>
                    {open && <BookingPanel row={open} />}
                </SheetContent>
            </Sheet>
        </>
    );
}

function BookingPanel({ row }: { row: Row }) {
    return (
        <>
            <SheetHeader>
                <SheetTitle>
                    {row.channel} · {row.bookingCode}
                </SheetTitle>
                <SheetDescription>{row.guest ?? 'OTA guest'}</SheetDescription>
            </SheetHeader>
            <div className="flex flex-col gap-5 overflow-y-auto px-4 pb-4">
                {row.error && row.retry && (
                    <Alert variant="destructive">
                        <AlertTitle>This booking is not saved</AlertTitle>
                        <AlertDescription className="flex flex-col items-start gap-2">
                            {row.error}
                            <Form
                                {...retry.form({
                                    property: row.propertyCode,
                                    revision: row.id,
                                })}
                                options={{ preserveScroll: true }}
                            >
                                {({ processing }) => (
                                    <Button
                                        type="submit"
                                        size="sm"
                                        variant="outline"
                                        disabled={processing}
                                        focusableWhenDisabled
                                    >
                                        {processing ? (
                                            <Spinner data-icon="inline-start" />
                                        ) : (
                                            <RotateCcw data-icon="inline-start" />
                                        )}
                                        Retry
                                    </Button>
                                )}
                            </Form>
                        </AlertDescription>
                    </Alert>
                )}
                <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <Line label="Booked">{fullTime(row.bookedAt)}</Line>
                    <Line label="Arrival">
                        <DateText date={row.arrival} />
                    </Line>
                    <Line label="Departure">
                        <DateText date={row.departure} />
                    </Line>
                    <Line label="Total">{money(row)}</Line>
                    <Line label="Paid to">{row.collectedBy ?? '—'}</Line>
                    <Line label="Reservation">
                        {row.reservationReference ?? '—'}
                    </Line>
                </dl>
                {row.reservationUrl && (
                    <Link
                        href={row.reservationUrl}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Open reservation
                    </Link>
                )}

                <section className="flex flex-col gap-2">
                    <h3 className="font-heading text-sm font-medium">Rooms</h3>
                    {row.rooms.map((room, position) => (
                        <div
                            key={position}
                            className="flex flex-col gap-1 rounded-lg border p-3 text-sm"
                        >
                            <span className="flex justify-between gap-2 font-medium">
                                {room.name ?? 'Room not mapped'}
                                <span className="tabular-nums">
                                    {money({
                                        amount: room.amount,
                                        currency: row.currency,
                                    })}
                                </span>
                            </span>
                            <span className="text-muted-foreground">
                                {[
                                    room.ratePlan,
                                    `${room.adults} ${room.adults === 1 ? 'adult' : 'adults'}`,
                                    room.children > 0 &&
                                        `${room.children} ${room.children === 1 ? 'child' : 'children'}`,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </span>
                            {Object.entries(room.nights).map(
                                ([date, price]) => (
                                    <span
                                        key={date}
                                        className="flex justify-between text-muted-foreground tabular-nums"
                                    >
                                        <span>{formatDate(date)}</span>
                                        <span>{price}</span>
                                    </span>
                                ),
                            )}
                        </div>
                    ))}
                </section>

                <section className="flex flex-col gap-2">
                    <h3 className="font-heading text-sm font-medium">
                        Messages from the channel
                    </h3>
                    <ul className="flex flex-col gap-2">
                        {row.revisions.map((revision) => (
                            <li
                                key={revision.id}
                                className="flex items-center justify-between gap-2 text-sm"
                            >
                                <StatusBadge status={revision.kind} />
                                <span className="text-muted-foreground tabular-nums">
                                    {!revision.saved && 'Not saved · '}
                                    {shortTime(revision.receivedAt)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </>
    );
}

function Line({ label, children }: { label: string; children: ReactNode }) {
    return (
        <>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right tabular-nums">{children}</dd>
        </>
    );
}
