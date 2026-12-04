import { StayList } from '@/components/pms/owner/stay-list';
import { useIsMobile } from '@/hooks/use-mobile';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BedDouble,
    CalendarCheck,
    CalendarDays,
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
import { NightlyBookingsChart } from '@/components/pms/owner/nightly-bookings-chart';
import { cn } from '@/lib/utils';
import { bookings, show, summary } from '@/routes/owner';

export default function OwnerShow({
    propertyName,
    propertyCode,
    ownerName,
    units,
    stats,
    nightlyBookings,
    upcoming,
    showAmounts,
    currency,
}: {
    propertyName: string;
    propertyCode: string;
    ownerName: string;
    units: App.Data.UnitOwners.OwnerUnitData[];
    stats: App.Data.UnitOwners.OwnerDashboardStatsData;
    nightlyBookings: { date: string; booked: number }[];
    upcoming: App.Data.UnitOwners.OwnerStayRowData[];
    showAmounts: boolean;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const mobile = useIsMobile();
    const tileGrid = showAmounts
        ? 'grid-cols-2 md:grid-cols-3 max-md:*:last:col-span-2'
        : 'grid-cols-2';

    return (
        <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <Head title={propertyName} />
            <PageHeader title={propertyName} description={ownerName} />

            <section className="flex flex-col gap-4 border-y py-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="font-heading text-lg font-semibold">
                            Units booked per night
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {new Intl.DateTimeFormat(undefined, {
                                month: 'long',
                                year: 'numeric',
                                timeZone: 'UTC',
                            }).format(
                                new Date(
                                    nightlyBookings[0].date + 'T00:00:00Z',
                                ),
                            )}
                            {' · '}
                            {stats.occupancyPercentThisMonth === null
                                ? 'No available nights'
                                : `${stats.occupancyPercentThisMonth}% monthly occupancy`}
                        </p>
                    </div>
                    <Link
                        href={summary({ property: propertyCode })}
                        className={buttonVariants({
                            variant: 'outline',
                            size: 'sm',
                        })}
                    >
                        Annual summary <ArrowRight data-icon="inline-end" />
                    </Link>
                </div>
                <NightlyBookingsChart nights={nightlyBookings} />
            </section>

            <div className={cn('grid gap-3', tileGrid)}>
                <OwnerStatTile
                    title="Nights booked this month"
                    icon={CalendarCheck}
                    figure={stats.nightsBookedThisMonth}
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
                <h2 className="font-heading text-lg font-semibold">
                    Your units
                </h2>
                {units.length === 0 ? (
                    <EmptyState
                        icon={BedDouble}
                        title="No units assigned"
                        description="Your units and ownership dates appear here once the property assigns them."
                    />
                ) : mobile ? (
                    <ul className="divide-y border-y text-sm">
                        {units.map((unit) => (
                            <li
                                key={`${unit.roomId}-${unit.since}`}
                                className="grid gap-1 py-3"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <strong>Unit {unit.roomNumber}</strong>
                                    {unit.current && (
                                        <Badge variant="secondary">
                                            Current
                                        </Badge>
                                    )}
                                </div>
                                <p>{unit.roomTypeName}</p>
                                <p className="text-muted-foreground">
                                    From <DateText date={unit.since} />
                                    {unit.until && (
                                        <>
                                            {' '}
                                            through{' '}
                                            <DateText date={unit.until} />
                                        </>
                                    )}
                                </p>
                            </li>
                        ))}
                    </ul>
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
                    <h2 className="font-heading text-lg font-semibold">
                        Next stays
                    </h2>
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
                ) : mobile ? (
                    <StayList
                        stays={upcoming}
                        currency={currency}
                        showAmounts={showAmounts}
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
