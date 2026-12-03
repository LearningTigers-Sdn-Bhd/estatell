import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BedDouble,
    CalendarCheck,
    CalendarDays,
    ChartColumn,
    Wallet,
} from 'lucide-react';
import { DateText, formatDate } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { MoneyText } from '@/components/pms/money-text';
import { OwnerStatTile } from '@/components/pms/owner/owner-stat-tile';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { Badge } from '@/components/ui/badge';
import { buttonVariants } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { bookings, show } from '@/routes/owner';

export default function OwnerShow({
    propertyName,
    propertyCode,
    ownerName,
    units,
    stats,
    upcoming,
    showAmounts,
    currency,
}: {
    propertyName: string;
    propertyCode: string;
    ownerName: string;
    units: App.Data.UnitOwners.OwnerUnitData[];
    stats: App.Data.UnitOwners.OwnerDashboardStatsData;
    upcoming: App.Data.UnitOwners.OwnerStayRowData[];
    showAmounts: boolean;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const tileGrid = showAmounts
        ? 'grid-cols-2 lg:grid-cols-4'
        : 'grid-cols-1 sm:grid-cols-3';

    return (
        <div className="flex flex-1 flex-col gap-4 p-4">
            <Head title={propertyName} />
            <PageHeader title={propertyName} description={ownerName} />

            <div
                className={cn(
                    'grid gap-px overflow-hidden rounded-lg border bg-border',
                    tileGrid,
                )}
            >
                <OwnerStatTile
                    title="Nights booked this month"
                    icon={CalendarCheck}
                    figure={stats.nightsBookedThisMonth}
                />
                <OwnerStatTile
                    title="Occupancy this month"
                    icon={ChartColumn}
                    figure={
                        stats.occupancyPercentThisMonth === null
                            ? '—'
                            : `${stats.occupancyPercentThisMonth}%`
                    }
                />
                <OwnerStatTile
                    title="Arrivals in the next 7 days"
                    icon={CalendarDays}
                    figure={stats.arrivalsNext7Days}
                />
                {showAmounts && (
                    <OwnerStatTile
                        title="Room revenue this month"
                        icon={Wallet}
                        figure={
                            stats.amountThisMonth === null ? (
                                '—'
                            ) : (
                                <MoneyText
                                    amount={stats.amountThisMonth}
                                    currency={currency}
                                />
                            )
                        }
                    />
                )}
            </div>

            <section className="flex flex-col gap-2">
                <h2 className="text-sm font-medium">Your units</h2>
                {units.length === 0 ? (
                    <EmptyState
                        icon={BedDouble}
                        title="No units assigned"
                        description="Your units and ownership dates appear here once the property assigns them."
                    />
                ) : (
                    <div className="rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Unit</TableHead>
                                    <TableHead>Room type</TableHead>
                                    <TableHead>From</TableHead>
                                    <TableHead>Through</TableHead>
                                    <TableHead>Ownership</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {units.map((unit) => (
                                    <TableRow
                                        key={`${unit.roomId}-${unit.since}`}
                                    >
                                        <TableCell className="font-medium tabular-nums">
                                            {unit.roomNumber}
                                        </TableCell>
                                        <TableCell>
                                            {unit.roomTypeName}
                                        </TableCell>
                                        <TableCell>
                                            <DateText date={unit.since} />
                                        </TableCell>
                                        <TableCell>
                                            <DateText date={unit.until} />
                                        </TableCell>
                                        <TableCell>
                                            {unit.current && (
                                                <Badge variant="secondary">
                                                    Current
                                                </Badge>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </section>

            <section className="flex flex-col gap-2">
                <div className="flex items-center justify-between gap-3">
                    <h2 className="text-sm font-medium">Next stays</h2>
                    <Link
                        href={bookings(propertyCode)}
                        className={buttonVariants({
                            variant: 'ghost',
                            size: 'sm',
                        })}
                    >
                        View bookings
                        <ArrowRight data-icon="inline-end" />
                    </Link>
                </div>
                {upcoming.length === 0 ? (
                    <EmptyState
                        icon={CalendarDays}
                        title="No upcoming stays"
                        description="The next stays booked in your units appear here."
                    />
                ) : (
                    <div className="rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Unit</TableHead>
                                    <TableHead>Stay</TableHead>
                                    <TableHead>Guests</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Source</TableHead>
                                    {showAmounts && (
                                        <TableHead className="text-right">
                                            Room revenue
                                            {currency && ` (${currency.code})`}
                                        </TableHead>
                                    )}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {upcoming.map((stay, index) => (
                                    <TableRow
                                        key={`${stay.roomNumber}-${stay.firstNight}-${index}`}
                                    >
                                        <TableCell>
                                            <span className="font-medium tabular-nums">
                                                {stay.roomNumber}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {stay.roomTypeName}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            <span className="tabular-nums">
                                                {formatDate(stay.firstNight)} –{' '}
                                                {formatDate(stay.lastNight)}
                                            </span>
                                            <span className="block text-xs text-muted-foreground tabular-nums">
                                                {stay.nights}{' '}
                                                {stay.nights === 1
                                                    ? 'night'
                                                    : 'nights'}
                                            </span>
                                        </TableCell>
                                        <TableCell>{stay.guests}</TableCell>
                                        <TableCell>
                                            <StatusBadge status={stay.status} />
                                        </TableCell>
                                        <TableCell>
                                            {stay.source ?? '—'}
                                        </TableCell>
                                        {showAmounts && (
                                            <TableCell className="text-right">
                                                {stay.amount === null ? (
                                                    '—'
                                                ) : (
                                                    <MoneyText
                                                        amount={stay.amount}
                                                        currency={currency}
                                                        plain
                                                    />
                                                )}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </section>
        </div>
    );
}

OwnerShow.layout = (props: { propertyCode: string; propertyName: string }) => ({
    breadcrumbs: [
        { title: props.propertyName, href: show(props.propertyCode) },
    ],
});
