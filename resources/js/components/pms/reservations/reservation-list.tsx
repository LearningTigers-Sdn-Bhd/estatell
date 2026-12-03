import { Link, router } from '@inertiajs/react';
import { useMemo } from 'react';
import type { ReactNode } from 'react';
import { BookingSourceBadge } from '@/components/pms/booking-source-badge';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import type { DataTablePagination } from '@/components/pms/data-table';
import { DateText } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import { RoomTotalLabel } from '@/components/pms/room-total-label';
import { StatusBadge } from '@/components/pms/status-badge';
import { cn } from '@/lib/utils';
import {
    ReservationMarkers,
    ReservationPackageLine,
    ExternalReference,
    reservationSubtitle,
} from './reservation-parts';
import { show } from '@/routes/reservations';
import { RoomBox } from './room-box';

type Item = App.Data.Reservations.ReservationListItemData;

const column = dataTableColumns<Item>();

/**
 * The List view: one row per reservation, sorted by column header on the server. With `withDietary` (the Diet tab) a
 * Dietary remarks column shows the full text after the booker.
 */
export function ReservationList({
    reservations,
    currency,
    sort,
    onSortChange,
    pagination,
    empty,
    withDietary = false,
}: {
    reservations: Item[];
    currency: App.Data.Property.CurrencyData | null;
    withDietary?: boolean;
    sort: string;
    onSortChange: (sort: string) => void;
    pagination: DataTablePagination;
    empty: ReactNode;
}) {
    const columns = useMemo(
        () => [
            column.accessor('reference', {
                header: 'Ref',
                cell: (info) => (
                    <Link
                        href={show.url({ reservation: info.row.original.id })}
                        onClick={(event) => event.stopPropagation()}
                        className="font-medium tabular-nums underline-offset-4 hover:underline"
                    >
                        {info.getValue()}
                    </Link>
                ),
            }),
            column.display({
                id: 'booker',
                header: 'Booker',
                cell: (info) => (
                    <span className="flex min-w-0 flex-col gap-0.5">
                        <span className="flex items-center gap-1.5">
                            <span className="font-medium">
                                {info.row.original.title}
                            </span>
                            <ReservationMarkers
                                reservation={info.row.original}
                            />
                        </span>
                        <span className="text-xs text-muted-foreground">
                            {reservationSubtitle(info.row.original, {
                                withReference: false,
                            })}
                        </span>
                        <ReservationPackageLine
                            reservation={info.row.original}
                            className="max-w-96"
                        />
                    </span>
                ),
            }),
            ...(withDietary
                ? [
                      column.accessor('dietary', {
                          header: 'Dietary remarks',
                          enableSorting: false,
                          cell: (info) => (
                              <span className="block max-w-80 text-sm break-words whitespace-normal">
                                  {info.getValue()}
                              </span>
                          ),
                      }),
                  ]
                : []),
            column.accessor('firstArrival', {
                id: 'arrival',
                header: 'Stay',
                cell: (info) => (
                    <span className="flex flex-col">
                        <span className="flex items-center gap-1">
                            <DateText date={info.getValue()} /> →{' '}
                            <DateText date={info.row.original.lastDeparture} />
                        </span>
                        <span className="text-xs text-muted-foreground tabular-nums">
                            {info.row.original.stayLabel ??
                                `${info.row.original.nights} ${info.row.original.nights === 1 ? 'night' : 'nights'}`}
                        </span>
                    </span>
                ),
            }),
            column.accessor('unitCount', {
                header: 'Units',
                enableSorting: false,
                cell: (info) => (
                    <span className="tabular-nums">{info.getValue()}</span>
                ),
            }),
            column.display({
                id: 'rooms',
                header: 'Rooms',
                cell: (info) => (
                    <RoomBox box={info.row.original.roomBox} inline />
                ),
            }),
            column.display({
                id: 'source',
                header: 'Source',
                cell: (info) => (
                    <span className="flex items-center gap-2">
                        <BookingSourceBadge source={info.row.original.source} />
                        <span className="flex flex-col">
                            <span>{info.row.original.source.name}</span>
                            <ExternalReference
                                reservation={info.row.original}
                            />
                        </span>
                    </span>
                ),
            }),
            column.accessor('total', {
                header: () => <RoomTotalLabel />,
                cell: (info) => (
                    <MoneyText amount={info.getValue()} currency={currency} />
                ),
            }),
            column.accessor('paid', {
                header: 'Paid',
                enableSorting: false,
                cell: (info) => (
                    <span className="flex flex-col">
                        <MoneyText
                            amount={info.getValue()}
                            currency={currency}
                        />
                        {Number(info.row.original.billedToCompany) > 0 && (
                            <span className="text-xs text-muted-foreground">
                                +{' '}
                                <MoneyText
                                    amount={info.row.original.billedToCompany}
                                    currency={currency}
                                />{' '}
                                billed to company
                            </span>
                        )}
                    </span>
                ),
            }),
            column.accessor('balance', {
                header: 'Balance',
                cell: (info) => (
                    <span className="flex flex-col items-start gap-1">
                        <span
                            className={cn(
                                Number(info.getValue()) > 0 &&
                                    'text-destructive',
                            )}
                        >
                            <MoneyText
                                amount={info.getValue()}
                                currency={currency}
                            />
                        </span>
                        {info.row.original.depositHeld && (
                            <StatusBadge
                                status={info.row.original.depositHeld}
                                dot={false}
                            />
                        )}
                    </span>
                ),
            }),
            column.display({
                id: 'status',
                header: 'Status',
                cell: (info) => (
                    <StatusBadge status={info.row.original.status} />
                ),
            }),
        ],
        [currency, withDietary],
    );

    return (
        <DataTable
            columns={columns}
            data={reservations}
            getRowId={(row) => String(row.id)}
            sort={sort}
            onSortChange={onSortChange}
            pagination={pagination}
            onRowClick={(row) =>
                router.visit(show.url({ reservation: row.id }))
            }
            empty={empty}
        />
    );
}
