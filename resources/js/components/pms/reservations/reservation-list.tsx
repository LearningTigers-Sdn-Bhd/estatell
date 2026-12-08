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
type Layout = App.Data.Reports.ReportLayoutData;

const column = dataTableColumns<Item>();

/** The column id of a layout key, where they differ: Stay sorts by arrival. */
const COLUMN_IDS: Record<string, string> = { stay: 'arrival' };

/** The field that always shows, wherever it is placed: the reference opens the reservation. */
export const LOCKED_FIELDS = ['reference'];

/** A text field the property can show: plain text that wraps, or nothing. */
function textColumn(
    id: string,
    header: string,
    value: (item: Item) => string | null,
) {
    return column.display({
        id,
        header,
        cell: (info) => (
            <span className="block max-w-80 text-sm break-words whitespace-normal">
                {value(info.row.original)}
            </span>
        ),
    });
}

/**
 * The List view: one row per reservation, sorted by column header on the server. The columns are the visible fields of
 * the property's layout (`ReportKey::Reservations`), in its order and alignment; Reference always shows. On the Diet tab
 * (`withDietary`) the Dietary remarks column shows even when hidden, after the booker.
 */
export function ReservationList({
    reservations,
    currency,
    layout,
    sort,
    onSortChange,
    pagination,
    empty,
    withDietary = false,
}: {
    reservations: Item[];
    currency: App.Data.Property.CurrencyData | null;
    layout: Layout;
    withDietary?: boolean;
    sort: string;
    onSortChange: (sort: string) => void;
    pagination: DataTablePagination;
    empty: ReactNode;
}) {
    const visible = useMemo(() => {
        const keys = layout.columns
            .filter((one) => one.visible || LOCKED_FIELDS.includes(one.key))
            .map((one) => one.key);

        if (withDietary && !keys.includes('dietary_remarks')) {
            keys.splice(keys.indexOf('booker') + 1, 0, 'dietary_remarks');
        }

        return keys;
    }, [layout, withDietary]);
    const showsBilled = visible.includes('billed');

    const columns = useMemo(() => {
        const byKey = {
            reference: column.accessor('reference', {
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
            booker: column.display({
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
            stay: column.accessor('firstArrival', {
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
            units: column.accessor('unitCount', {
                id: 'units',
                header: 'Units',
                enableSorting: false,
                cell: (info) => (
                    <span className="tabular-nums">{info.getValue()}</span>
                ),
            }),
            rooms: column.display({
                id: 'rooms',
                header: 'Rooms',
                cell: (info) => (
                    <RoomBox box={info.row.original.roomBox} inline />
                ),
            }),
            source: column.display({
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
            status: column.display({
                id: 'status',
                header: 'Status',
                cell: (info) => (
                    <StatusBadge status={info.row.original.status} />
                ),
            }),
            total: column.accessor('total', {
                header: () => <RoomTotalLabel />,
                cell: (info) => (
                    <MoneyText amount={info.getValue()} currency={currency} />
                ),
            }),
            paid: column.accessor('paid', {
                header: 'Paid',
                enableSorting: false,
                cell: (info) => (
                    <span className="flex flex-col">
                        <MoneyText
                            amount={info.getValue()}
                            currency={currency}
                        />
                        {!showsBilled &&
                            Number(info.row.original.billedToCompany) > 0 && (
                                <span className="text-xs text-muted-foreground">
                                    +{' '}
                                    <MoneyText
                                        amount={
                                            info.row.original.billedToCompany
                                        }
                                        currency={currency}
                                    />{' '}
                                    billed to company
                                </span>
                            )}
                    </span>
                ),
            }),
            balance: column.accessor('balance', {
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
            billed: column.accessor('billedToCompany', {
                id: 'billed',
                header: 'Billed',
                enableSorting: false,
                cell: (info) => (
                    <MoneyText amount={info.getValue()} currency={currency} />
                ),
            }),
            market_segment: textColumn(
                'market_segment',
                'Market segment',
                (item) => item.marketSegment,
            ),
            sales_person: textColumn(
                'sales_person',
                'Sales person',
                (item) => item.salesPerson,
            ),
            company: textColumn('company', 'Company', (item) => item.company),
            meal_plan: textColumn(
                'meal_plan',
                'Meal plan',
                (item) => item.mealPlan,
            ),
            housekeeping_remarks: textColumn(
                'housekeeping_remarks',
                'Housekeeping remarks',
                (item) => item.housekeepingRemarks,
            ),
            dietary_remarks: textColumn(
                'dietary_remarks',
                'Dietary remarks',
                (item) => item.dietary,
            ),
            package_remarks: textColumn(
                'package_remarks',
                'Package remarks',
                (item) => item.packageRemarks,
            ),
            payment_remarks: textColumn(
                'payment_remarks',
                'Payment remarks',
                (item) => item.paymentRemarks,
            ),
        };

        return visible.flatMap((key) =>
            key in byKey ? [byKey[key as keyof typeof byKey]] : [],
        );
    }, [currency, visible, showsBilled]);
    const columnAlign = Object.fromEntries(
        layout.columns.map((one) => [
            COLUMN_IDS[one.key] ?? one.key,
            one.align,
        ]),
    );

    return (
        <DataTable
            columns={columns}
            data={reservations}
            getRowId={(row) => String(row.id)}
            columnAlign={columnAlign}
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
