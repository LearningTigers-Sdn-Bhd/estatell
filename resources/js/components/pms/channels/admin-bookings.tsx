import { Form, Link, router } from '@inertiajs/react';
import {
    CalendarRange,
    Check,
    ExternalLink,
    Filter,
    MoveRight,
    RotateCcw,
    X,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    BookingDateFilter,
    isFiltered,
    money,
} from '@/components/pms/channels/manager-bookings';
import type { ManagerBookingsProps } from '@/components/pms/channels/manager-bookings';
import { fullTime, shortTime } from '@/components/pms/channels/manager-time';
import { RefreshButton } from '@/components/pms/channels/manager-toolbar';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
import { FilterBar } from '@/components/pms/filter-bar';
import { toPaginationData } from '@/components/pms/pagination-footer';
import { StatusBadge } from '@/components/pms/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import { ButtonGroup } from '@/components/ui/button-group';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { retry } from '@/routes/admin/properties/channels/revisions';

type Row = App.Data.Channels.Dashboard.BookingRowData;

const column = dataTableColumns<Row>();

/**
 * The estatell team's OTA bookings, laid out as the channel manager lists them: search with Advanced search and
 * Refresh, one row per booking with View, and a side panel with Info and Revisions.
 */
export function AdminBookings({
    bookings,
    channels,
    dates,
    filters,
    showProperty,
}: ManagerBookingsProps & { showProperty: boolean }) {
    const [open, setOpen] = useState<Row | null>(null);
    const [advanced, setAdvanced] = useState(
        filters.status !== '' ||
            filters.channel !== '' ||
            filters.from !== '' ||
            filters.to !== '',
    );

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
        column.accessor('bookingCode', {
            header: 'Booking no.',
            enableSorting: false,
            cell: (info) => (
                <span className="flex flex-col tabular-nums">
                    {info.getValue()}
                    <span className="text-xs text-muted-foreground">
                        {info.row.original.channel}
                    </span>
                </span>
            ),
        }),
        ...(showProperty
            ? [
                  column.accessor('propertyName', {
                      header: 'Property',
                      enableSorting: false,
                  }),
              ]
            : []),
        column.accessor('guest', {
            header: 'Customer',
            enableSorting: false,
            cell: (info) => info.getValue() ?? '—',
        }),
        column.accessor('bookedAt', {
            header: 'Booked',
            enableSorting: false,
            cell: (info) => (
                <span className="whitespace-nowrap tabular-nums">
                    {fullTime(info.getValue())}
                </span>
            ),
        }),
        column.accessor('arrival', {
            header: 'Dates',
            enableSorting: false,
            cell: (info) => <Stay row={info.row.original} />,
        }),
        column.accessor('rooms', {
            header: 'Rooms',
            enableSorting: false,
            cell: (info) => (
                <span className="tabular-nums">{info.getValue().length}</span>
            ),
        }),
        column.accessor('error', {
            header: 'Saved',
            enableSorting: false,
            cell: (info) =>
                info.getValue() === null ? (
                    <Check aria-label="Saved" className="size-4 text-success" />
                ) : (
                    <X
                        aria-label="Not saved"
                        className="size-4 text-destructive"
                    />
                ),
        }),
        column.accessor('amount', {
            header: 'Total',
            enableSorting: false,
            cell: (info) => (
                <span className="tabular-nums">{money(info.row.original)}</span>
            ),
        }),
        column.display({
            id: 'actions',
            header: 'Actions',
            cell: (info) => (
                <Button
                    variant="link"
                    size="sm"
                    onClick={(event) => {
                        event.stopPropagation();
                        setOpen(info.row.original);
                    }}
                >
                    View
                </Button>
            ),
        }),
    ];

    return (
        <>
            <div className="flex flex-col gap-2">
                <FilterBar
                    search={filters.search}
                    onSearchChange={(search) => visit({ search })}
                    searchPlaceholder="Search"
                >
                    <ButtonGroup>
                        <Button
                            variant="outline"
                            aria-pressed={advanced}
                            onClick={() => setAdvanced(!advanced)}
                        >
                            <Filter data-icon="inline-start" />
                            Advanced search
                        </Button>
                        <RefreshButton only={['bookings']} />
                    </ButtonGroup>
                </FilterBar>
                {advanced && (
                    <div className="flex flex-wrap items-center gap-2">
                        <EnumSelect
                            options={[
                                { value: 'new', label: 'New' },
                                { value: 'modified', label: 'Modified' },
                                { value: 'cancelled', label: 'Cancelled' },
                                { value: 'not_saved', label: 'Not saved' },
                            ]}
                            value={filters.status}
                            onValueChange={(status) => visit({ status })}
                            allLabel="All statuses"
                            aria-label="Status"
                            className="w-40"
                        />
                        <EnumSelect
                            options={channels}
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
                    </div>
                )}
            </div>

            <DataTable
                columns={columns}
                data={bookings.data}
                getRowId={(row) => String(row.id)}
                sort=""
                onSortChange={() => {}}
                onRowClick={setOpen}
                columnAlign={{ amount: 'right', actions: 'right' }}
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
                <SheetContent className="data-[side=right]:sm:max-w-xl">
                    {open && <BookingPanel row={open} />}
                </SheetContent>
            </Sheet>
        </>
    );
}

function Stay({ row }: { row: Row }) {
    if (!row.arrival) {
        return '—';
    }

    return (
        <span className="flex items-center gap-2 tabular-nums">
            {formatDate(row.arrival)}
            {row.departure && (
                <>
                    <MoveRight
                        aria-label="to"
                        className="size-3.5 text-muted-foreground"
                    />
                    {formatDate(row.departure)}
                </>
            )}
        </span>
    );
}

function nights(row: Row): number | null {
    if (!row.arrival || !row.departure) {
        return null;
    }

    return Math.round(
        (Date.parse(row.departure) - Date.parse(row.arrival)) / 86_400_000,
    );
}

/** One booking: Info with the stay, rooms and prices, and Revisions with each message the OTA sent. */
function BookingPanel({ row }: { row: Row }) {
    const adults = row.rooms.reduce((sum, room) => sum + room.adults, 0);
    const children = row.rooms.reduce((sum, room) => sum + room.children, 0);

    return (
        <>
            <SheetHeader>
                <SheetTitle>Booking {row.bookingCode}</SheetTitle>
            </SheetHeader>
            <Tabs
                defaultValue="info"
                className="min-h-0 flex-1 gap-4 overflow-y-auto px-4 pb-4"
            >
                <div className="flex items-center justify-between gap-2">
                    <TabsList variant="line">
                        <TabsTrigger value="info">Info</TabsTrigger>
                        <TabsTrigger value="revisions">Revisions</TabsTrigger>
                    </TabsList>
                    {row.reservationUrl && (
                        <Link
                            href={row.reservationUrl}
                            className={buttonVariants({
                                variant: 'outline',
                                size: 'sm',
                            })}
                        >
                            <ExternalLink data-icon="inline-start" />
                            Open reservation
                        </Link>
                    )}
                </div>

                <TabsContent value="info" className="flex flex-col gap-5">
                    {row.error && row.retry && (
                        <Alert variant="destructive">
                            <AlertTitle>This booking is not saved</AlertTitle>
                            <AlertDescription className="flex flex-col items-start gap-2">
                                {row.error}
                                <RetryButton row={row} />
                            </AlertDescription>
                        </Alert>
                    )}
                    <Details>
                        <Line label="Status">
                            <StatusBadge status={row.status} />
                        </Line>
                        <Line label="Source / OTA">{row.channel}</Line>
                        <Line label="Booking no.">{row.bookingCode}</Line>
                        <Line label="Booked">{fullTime(row.bookedAt)}</Line>
                        <Line label="Received">
                            {shortTime(row.receivedAt)}
                        </Line>
                        <Line label="Property">{row.propertyName}</Line>
                        <Line label="Reservation">
                            {row.reservationReference ?? '—'}
                        </Line>
                    </Details>

                    <Section title="Check-in details">
                        <Details>
                            <Line label="Check-in">
                                {row.arrival ? formatDate(row.arrival) : '—'}
                            </Line>
                            <Line label="Check-out">
                                {row.departure
                                    ? formatDate(row.departure)
                                    : '—'}
                            </Line>
                            <Line label="Arrival time">
                                {row.arrivalTime ?? 'N/A'}
                            </Line>
                            <Line label="Nights">{nights(row) ?? '—'}</Line>
                            <Line label="Rooms">{row.rooms.length}</Line>
                            <Line label="Occupancy">
                                A: {adults} C: {children}
                            </Line>
                        </Details>
                    </Section>

                    <Section title="Customer">
                        <Details>
                            <Line label="Name">{row.guest ?? '—'}</Line>
                        </Details>
                    </Section>

                    <Section title="Rooms">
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
                    </Section>

                    {row.services.length > 0 && (
                        <Section title="Add-ons">
                            <Details>
                                {row.services.map((service, position) => (
                                    <Line key={position} label={service.name}>
                                        {[
                                            service.persons !== null &&
                                                `${service.persons} ${service.persons === 1 ? 'person' : 'persons'}`,
                                            service.nights !== null &&
                                                `${service.nights} ${service.nights === 1 ? 'night' : 'nights'}`,
                                            service.total !== null &&
                                                money({
                                                    amount: service.total,
                                                    currency: row.currency,
                                                }),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </Line>
                                ))}
                            </Details>
                        </Section>
                    )}

                    <Section title="Payment">
                        <Details>
                            <Line label="Total">{money(row)}</Line>
                            <Line label="OTA promotion">
                                {row.promotions.length === 0
                                    ? '—'
                                    : row.promotions.join(' · ')}
                            </Line>
                            <Line label="Paid to">
                                {row.collectedBy ?? '—'}
                            </Line>
                            <Line label="OTA commission">
                                {row.otaCommission === null
                                    ? '—'
                                    : money({
                                          amount: row.otaCommission,
                                          currency: row.currency,
                                      })}
                            </Line>
                            {row.taxes.map((tax, position) => (
                                <Line key={position} label={tax.name}>
                                    {[
                                        tax.total !== null &&
                                            money({
                                                amount: tax.total,
                                                currency: row.currency,
                                            }),
                                        tax.collectedByOta
                                            ? 'collected by the OTA'
                                            : tax.included
                                              ? 'included'
                                              : 'not included, says the OTA',
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </Line>
                            ))}
                        </Details>
                    </Section>
                </TabsContent>

                <TabsContent value="revisions" className="flex flex-col gap-2">
                    <ul className="flex flex-col divide-y rounded-lg border">
                        {row.revisions.map((revision) => (
                            <li
                                key={revision.id}
                                className="flex items-center justify-between gap-2 px-3 py-2 text-sm"
                            >
                                <span className="flex flex-col">
                                    <span className="font-medium tabular-nums">
                                        {shortTime(revision.receivedAt)}
                                    </span>
                                    {!revision.saved && (
                                        <span className="text-xs text-destructive">
                                            Not saved
                                        </span>
                                    )}
                                </span>
                                <StatusBadge status={revision.kind} />
                            </li>
                        ))}
                    </ul>
                </TabsContent>
            </Tabs>
        </>
    );
}

function RetryButton({ row }: { row: Row }) {
    return (
        <Form
            {...retry.form({ property: row.propertyCode, revision: row.id })}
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
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="flex flex-col gap-2">
            <h3 className="border-b pb-1 font-heading text-sm text-muted-foreground">
                {title}
            </h3>
            {children}
        </section>
    );
}

/** Label and value pairs with the labels right-aligned in a column, as the channel manager shows a booking. */
function Details({ children }: { children: ReactNode }) {
    return (
        <dl className="grid grid-cols-[minmax(0,10rem)_1fr] gap-x-3 gap-y-1.5 text-sm">
            {children}
        </dl>
    );
}

function Line({ label, children }: { label: string; children: ReactNode }) {
    return (
        <>
            <dt className="text-right text-muted-foreground">{label}:</dt>
            <dd className="min-w-0 tabular-nums">{children}</dd>
        </>
    );
}
