import { StayList } from '@/components/pms/owner/stay-list';
import { useIsMobile } from '@/hooks/use-mobile';
import { Head, router } from '@inertiajs/react';
import { addDays, format, parseISO } from 'date-fns';
import { CalendarDays } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import { DateText } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { MoneyText } from '@/components/pms/money-text';
import { PageHeader } from '@/components/pms/page-header';
import {
    PaginationFooter,
    toPaginationData,
} from '@/components/pms/pagination-footer';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { bookings as bookingsRoute } from '@/routes/owner';

type Stay = App.Data.UnitOwners.OwnerStayRowData;
type Row = Stay & { rowIndex: number };
const column = dataTableColumns<Row>();

export default function OwnerBookings({
    bookings,
    propertyCode,
    filters,
    roomOptions,
    showAmounts,
    currency,
}: {
    bookings: Illuminate.LengthAwarePaginator<number, Stay>;
    propertyCode: string;
    filters: { from: string; to: string; room: number | null };
    roomOptions: { value: string; label: string }[];
    showAmounts: boolean;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const mobile = useIsMobile();
    const [from, setFrom] = useState(filters.from);
    const [room, setRoom] = useState(filters.room?.toString() ?? 'all');
    const units = [{ value: 'all', label: 'All units' }, ...roomOptions];

    const columns = useMemo(
        () => [
            column.accessor('roomNumber', {
                header: 'Unit',
                enableSorting: false,
                cell: (info) => (
                    <div className="flex flex-col">
                        <span className="font-medium">{info.getValue()}</span>
                        <span className="text-xs text-muted-foreground">
                            {info.row.original.roomTypeName}
                        </span>
                    </div>
                ),
            }),
            column.accessor('firstNight', {
                header: 'First night',
                enableSorting: false,
                cell: (info) => <DateText date={info.getValue()} />,
            }),
            column.accessor('lastNight', {
                header: 'Last night',
                enableSorting: false,
                cell: (info) => <DateText date={info.getValue()} />,
            }),
            column.accessor('nights', {
                header: 'Nights',
                enableSorting: false,
                cell: (info) => (
                    <span className="tabular-nums">{info.getValue()}</span>
                ),
            }),
            column.accessor('guests', {
                header: 'Guests',
                enableSorting: false,
            }),
            column.accessor('status', {
                header: 'Status',
                enableSorting: false,
                cell: (info) => <StatusBadge status={info.getValue()} />,
            }),
            column.accessor('source', {
                header: 'Source',
                enableSorting: false,
                cell: (info) => info.getValue() ?? '—',
            }),
            ...(showAmounts
                ? [
                      column.accessor('amount', {
                          header: currency
                              ? `Room amount (${currency.code})`
                              : 'Room amount',
                          enableSorting: false,
                          cell: (info) => {
                              const amount = info.getValue();

                              return amount === null ? (
                                  '—'
                              ) : (
                                  <MoneyText
                                      amount={amount}
                                      currency={currency}
                                      plain
                                  />
                              );
                          },
                      }),
                  ]
                : []),
        ],
        [showAmounts, currency],
    );
    const rows = useMemo(
        () => bookings.data.map((stay, rowIndex) => ({ ...stay, rowIndex })),
        [bookings.data],
    );

    const empty = (
        <EmptyState
            icon={CalendarDays}
            title="No bookings in this range"
            description="Stays with an owned night in the selected dates will appear here."
        />
    );

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const to = new FormData(event.currentTarget).get('to');
        if (typeof to !== 'string') {
            return;
        }

        router.get(
            bookingsRoute.url(
                { property: propertyCode },
                {
                    query: {
                        from,
                        to,
                        room: room === 'all' ? null : room,
                    },
                },
            ),
        );
    };

    return (
        <div className="flex min-w-0 flex-1 flex-col gap-4 p-4">
            <Head title="Bookings" />
            <PageHeader
                title="Bookings"
                description="Stays with at least one night in a unit you own."
            />
            <form
                onSubmit={submit}
                className="grid grid-cols-2 items-end gap-2 md:flex md:flex-wrap"
            >
                <div className="flex min-w-0 flex-col gap-1.5">
                    <Label htmlFor="booking-from">From</Label>
                    <Input
                        id="booking-from"
                        type="date"
                        name="from"
                        value={from}
                        required
                        onChange={(event) => setFrom(event.target.value)}
                    />
                </div>
                <div className="flex min-w-0 flex-col gap-1.5">
                    <Label htmlFor="booking-to">To</Label>
                    <Input
                        id="booking-to"
                        type="date"
                        name="to"
                        defaultValue={filters.to}
                        required
                        min={from || undefined}
                        max={
                            from
                                ? format(
                                      addDays(parseISO(from), 366),
                                      'yyyy-MM-dd',
                                  )
                                : undefined
                        }
                    />
                </div>
                <div className="flex min-w-0 flex-col gap-1.5">
                    <Label htmlFor="booking-room">Unit</Label>
                    <Select
                        items={units}
                        name="room"
                        value={room}
                        onValueChange={(value) => setRoom(value ?? 'all')}
                    >
                        <SelectTrigger id="booking-room">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {units.map(({ value, label }) => (
                                <SelectItem key={value} value={value}>
                                    {label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <Button type="submit" variant="outline">
                    Apply filters
                </Button>
            </form>
            {mobile ? (
                <>
                    {rows.length ? (
                        <StayList
                            stays={rows}
                            currency={currency}
                            showAmounts={showAmounts}
                        />
                    ) : (
                        empty
                    )}
                    <PaginationFooter
                        pagination={toPaginationData(bookings.meta)}
                    />
                </>
            ) : (
                <DataTable
                    columns={columns}
                    data={rows}
                    getRowId={(row) => String(row.rowIndex)}
                    sort=""
                    onSortChange={() => undefined}
                    pagination={toPaginationData(bookings.meta)}
                    empty={empty}
                />
            )}
        </div>
    );
}

OwnerBookings.layout = (props: { propertyCode: string }) => ({
    breadcrumbs: [
        {
            title: 'Bookings',
            href: bookingsRoute({ property: props.propertyCode }),
        },
    ],
});
