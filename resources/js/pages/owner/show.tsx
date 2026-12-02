import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BedDouble,
    CalendarCheck,
    CalendarDays,
    ChartColumn,
    Wallet,
} from 'lucide-react';
import { DateText } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { MoneyText } from '@/components/pms/money-text';
import { OwnerStatTile } from '@/components/pms/owner/owner-stat-tile';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { Badge } from '@/components/ui/badge';
import { buttonVariants } from '@/components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import OwnerLayout from '@/layouts/owner-layout';
import { cn } from '@/lib/utils';
import { bookings } from '@/routes/owner';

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
    return (
        <div className="flex flex-col gap-6">
            <Head title={propertyName} />
            <PageHeader title={propertyName} description={ownerName} />

            <div
                className={cn(
                    'grid gap-4 sm:grid-cols-2',
                    showAmounts ? 'xl:grid-cols-4' : 'lg:grid-cols-3',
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

            <Card>
                <CardHeader>
                    <CardTitle>Your units</CardTitle>
                </CardHeader>
                <CardContent>
                    {units.length === 0 ? (
                        <EmptyState
                            icon={BedDouble}
                            title="No units assigned"
                            description="Your units and ownership dates appear here once the property assigns them."
                        />
                    ) : (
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
                    )}
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Next stays</CardTitle>
                    <CardAction>
                        <Link
                            href={bookings(propertyCode)}
                            className={buttonVariants({
                                variant: 'outline',
                                size: 'sm',
                            })}
                        >
                            View bookings
                            <ArrowRight data-icon="inline-end" />
                        </Link>
                    </CardAction>
                </CardHeader>
                <CardContent>
                    {upcoming.length === 0 ? (
                        <EmptyState
                            icon={CalendarDays}
                            title="No upcoming stays"
                            description="The next stays booked in your units appear here."
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Unit</TableHead>
                                    <TableHead>First night</TableHead>
                                    <TableHead>Last night</TableHead>
                                    <TableHead className="text-right">
                                        Nights
                                    </TableHead>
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
                                            <DateText date={stay.firstNight} />
                                        </TableCell>
                                        <TableCell>
                                            <DateText date={stay.lastNight} />
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {stay.nights}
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
                    )}
                </CardContent>
            </Card>
        </div>
    );
}

OwnerShow.layout = OwnerLayout;
