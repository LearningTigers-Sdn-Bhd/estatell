import { Link, router } from '@inertiajs/react';
import { useMemo } from 'react';
import type { ReactNode } from 'react';
import { BookingSourceBadge } from '@/components/pms/booking-source-badge';
import { DataTable, dataTableColumns } from '@/components/pms/data-table';
import type {
    ColumnAlignment,
    DataTablePagination,
} from '@/components/pms/data-table';
import { DateText } from '@/components/pms/date-text';
import { MoneyText } from '@/components/pms/money-text';
import { RoomTotalLabel } from '@/components/pms/room-total-label';
import { StatusBadge } from '@/components/pms/status-badge';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';
import {
    ReservationMarkers,
    ReservationPackageLine,
    ExternalReference,
    reservationSubtitle,
} from './reservation-parts';
import { reservationUrl } from './reservation-url';
import { ReservationGroupHeading } from './reservation-group-heading';
import { RoomBox } from './room-box';

type Item = App.Data.Reservations.ReservationListItemData;
type Layout = App.Data.Reports.ReportLayoutData;

const column = dataTableColumns<Item>();

/** The column id of a layout key, where they differ: Stay sorts by arrival. */
const COLUMN_IDS: Record<string, string> = { stay: 'arrival' };

/** The narrowest each column gets, by column id. */
const MIN_WIDTHS: Record<string, string> = {
    property: 'min-w-40',
    reference: 'min-w-32',
    booker: 'min-w-50',
    arrival: 'min-w-50',
    units: 'min-w-20',
    rooms: 'min-w-32',
    source: 'min-w-40',
    status: 'min-w-32',
    total: 'min-w-36',
    paid: 'min-w-36',
    balance: 'min-w-36',
    billed: 'min-w-36',
    market_segment: 'min-w-40',
    sales_person: 'min-w-40',
    company: 'min-w-50',
    meal_plan: 'min-w-50',
    housekeeping_remarks: 'min-w-60',
    dietary_remarks: 'min-w-60',
    package_remarks: 'min-w-60',
    payment_remarks: 'min-w-60',
};

/** Flex cells follow the alignment of their column: stacked lines, and pills that wrap. */
const STACK_ALIGN: Record<ColumnAlignment, string> = {
    left: 'items-start',
    center: 'items-center',
    right: 'items-end',
};

const WRAP_ALIGN: Record<ColumnAlignment, string> = {
    left: 'justify-start',
    center: 'justify-center',
    right: 'justify-end',
};

/** The money fields, the one that says "Billed to {reference}" first. */
const MONEY_FIELDS = ['balance', 'total', 'paid', 'billed'];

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
 * (`withDietary`) the Dietary remarks column shows even when hidden, after the booker. A grouped list (`groups`) has a
 * heading row above each group, and leaves out the rows of a folded one. Grouped by a room field it has one row per room,
 * and a booking's money shows once: its other rooms read "Billed to {reference}" in one money column.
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
    groups,
    isFolded,
    onToggleGroup,
    onRowClick,
}: {
    reservations: Item[];
    currency: App.Data.Property.CurrencyData | null;
    layout: Layout;
    withDietary?: boolean;
    /** The headings of this page, or none when the list is not grouped. */
    groups: App.Data.Reservations.ReservationGroupData[];
    isFolded: (key: string) => boolean;
    onToggleGroup: (key: string) => void;
    sort: string;
    onSortChange: (sort: string) => void;
    pagination: DataTablePagination;
    empty: ReactNode;
    /** What a row click does. Without it the row opens the reservation page; group mode opens its side panel. */
    onRowClick?: (item: Item) => void;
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
    const billedToColumn = MONEY_FIELDS.find((key) => visible.includes(key));

    const columns = useMemo(() => {
        const alignOf = (key: string): ColumnAlignment =>
            layout.columns.find((one) => one.key === key)?.align ?? 'left';
        const moneyHeader = (label: string) =>
            currency ? `${label} (${currency.code})` : label;
        /** A money cell, or where the money is when another room of the booking has it. */
        const money = (key: string, item: Item, cell: ReactNode) =>
            item.billedTo === null ? (
                cell
            ) : key === billedToColumn ? (
                <span className="text-xs text-muted-foreground">
                    Billed to {item.billedTo}
                </span>
            ) : null;
        const byKey = {
            property: column.accessor('propertyName', {
                header: 'Property',
                enableSorting: false,
                cell: (info) => info.getValue(),
            }),
            reference: column.accessor('reference', {
                header: 'Ref',
                cell: (info) => (
                    <Link
                        href={reservationUrl(info.row.original)}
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
                header: () => <RoomTotalLabel currency={currency} />,
                cell: (info) =>
                    money(
                        'total',
                        info.row.original,
                        <MoneyText
                            amount={info.getValue()}
                            currency={info.row.original.currency ?? currency}
                            plain={currency !== null}
                        />,
                    ),
            }),
            paid: column.accessor('paid', {
                header: moneyHeader('Paid'),
                enableSorting: false,
                cell: (info) =>
                    money(
                        'paid',
                        info.row.original,
                        <span className="flex flex-col">
                            <MoneyText
                                amount={info.getValue()}
                                currency={
                                    info.row.original.currency ?? currency
                                }
                                plain={currency !== null}
                            />
                            {!showsBilled &&
                                Number(info.row.original.billedToCompany) >
                                    0 && (
                                    <span className="text-xs text-muted-foreground">
                                        +{' '}
                                        <MoneyText
                                            amount={
                                                info.row.original
                                                    .billedToCompany
                                            }
                                            currency={
                                                info.row.original.currency ??
                                                currency
                                            }
                                            plain={currency !== null}
                                        />{' '}
                                        billed to company
                                    </span>
                                )}
                        </span>,
                    ),
            }),
            balance: column.accessor('balance', {
                header: moneyHeader('Balance'),
                cell: (info) =>
                    money(
                        'balance',
                        info.row.original,
                        <span
                            className={cn(
                                'flex flex-col gap-1',
                                STACK_ALIGN[alignOf('balance')],
                            )}
                        >
                            <span
                                className={cn(
                                    Number(info.getValue()) > 0 &&
                                        'text-destructive',
                                )}
                            >
                                <MoneyText
                                    amount={info.getValue()}
                                    currency={
                                        info.row.original.currency ?? currency
                                    }
                                    plain={currency !== null}
                                />
                            </span>
                            {info.row.original.depositHeld && (
                                <StatusBadge
                                    status={info.row.original.depositHeld}
                                    dot={false}
                                />
                            )}
                        </span>,
                    ),
            }),
            billed: column.accessor('billedToCompany', {
                id: 'billed',
                header: moneyHeader('Billed'),
                enableSorting: false,
                cell: (info) =>
                    money(
                        'billed',
                        info.row.original,
                        <MoneyText
                            amount={info.getValue()}
                            currency={info.row.original.currency ?? currency}
                            plain={currency !== null}
                        />,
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
            meal_plan: column.display({
                id: 'meal_plan',
                header: 'Meal plan',
                cell: (info) => (
                    <span
                        className={cn(
                            'flex flex-wrap gap-1',
                            WRAP_ALIGN[alignOf('meal_plan')],
                        )}
                    >
                        {info.row.original.meals.map((meal) => (
                            <Badge key={meal} variant="outline">
                                {meal}
                            </Badge>
                        ))}
                    </span>
                ),
            }),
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
    }, [currency, layout, visible, showsBilled, billedToColumn]);
    const columnAlign = Object.fromEntries(
        layout.columns.map((one) => [
            COLUMN_IDS[one.key] ?? one.key,
            one.align,
        ]),
    );

    const rowDecorations = Object.fromEntries(
        groups.flatMap((group) =>
            group.rowKeys.map((key, at) => [
                key,
                {
                    before:
                        at === 0 ? (
                            <ReservationGroupHeading
                                group={group}
                                folded={isFolded(group.key)}
                                onToggle={() => onToggleGroup(group.key)}
                            />
                        ) : undefined,
                    hidden: isFolded(group.key),
                },
            ]),
        ),
    );

    return (
        <DataTable
            columns={columns}
            data={reservations}
            getRowId={(row) => row.rowKey}
            columnAlign={columnAlign}
            columnMinWidth={MIN_WIDTHS}
            rowDecorations={rowDecorations}
            sort={sort}
            onSortChange={onSortChange}
            pagination={pagination}
            onRowClick={(row) =>
                onRowClick ? onRowClick(row) : router.visit(reservationUrl(row))
            }
            empty={empty}
        />
    );
}
