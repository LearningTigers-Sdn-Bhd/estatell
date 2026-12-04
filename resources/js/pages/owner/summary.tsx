import { MonthDisclosure } from '@/components/pms/owner/month-disclosure';
import { useIsMobile } from '@/hooks/use-mobile';
import { Head, router } from '@inertiajs/react';
import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';

import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import { MoneyText } from '@/components/pms/money-text';
import { PageHeader } from '@/components/pms/page-header';
import { Badge } from '@/components/ui/badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { summary } from '@/routes/owner';

type Month = App.Data.UnitOwners.OwnerMonthSummaryData;
type MonthRow = Omit<Month, 'amount'> & Partial<Pick<Month, 'amount'>>;

type Props = {
    propertyCode: string;
    propertyName: string;
    year: number;
    years: number[];
    currentMonth: string;
    months: MonthRow[];
    showAmounts: boolean;
    currency: App.Data.Property.CurrencyData | null;
    revenueNote: string | null;
    bookedSoFarLabel: string;
};

const monthFormat = new Intl.DateTimeFormat(undefined, {
    month: 'long',
    timeZone: 'UTC',
});

export default function OwnerSummary({
    propertyCode,
    propertyName,
    year,
    years,
    currentMonth,
    months,
    showAmounts,
    currency,
    revenueNote,
    bookedSoFarLabel,
}: Props) {
    const mobile = useIsMobile();
    return (
        <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <Head title="Summary" />
            <PageHeader
                title="Summary"
                description={propertyName}
                actions={
                    <Select
                        items={years.map((option) => ({
                            value: String(option),
                            label: String(option),
                        }))}
                        value={String(year)}
                        onValueChange={(value) =>
                            router.get(
                                summary(
                                    { property: propertyCode },
                                    { query: { year: value } },
                                ),
                            )
                        }
                    >
                        <SelectTrigger aria-label="Summary year">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {years.map((option) => (
                                <SelectItem key={option} value={String(option)}>
                                    {option}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                }
            />

            {months.every((month) => month.nightsOwned === 0) && (
                <p className="text-sm text-muted-foreground">
                    Monthly booking and occupancy figures appear here for the
                    dates you own a unit.
                </p>
            )}

            {months.some((month) => month.nightsOwned > 0) && (
                <section className="min-w-0 border-t pt-5">
                    <header className="mb-4">
                        <h2 className="font-heading text-lg font-semibold">
                            Booked nights by month
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {year} · Future months show bookings so far.
                        </p>
                    </header>

                    <ChartContainer
                        className="aspect-auto h-56 w-full"
                        config={{
                            nightsBooked: {
                                label: 'Booked nights',
                                color: 'var(--primary)',
                            },
                        }}
                    >
                        <BarChart
                            accessibilityLayer
                            data={months}
                            margin={{ left: 0, right: 8 }}
                        >
                            <CartesianGrid vertical={false} />
                            <XAxis
                                dataKey="month"
                                axisLine={false}
                                tickLine={false}
                                tickFormatter={(month: string) =>
                                    new Date(
                                        `${month}-01T00:00:00Z`,
                                    ).toLocaleDateString(undefined, {
                                        month: 'short',
                                        timeZone: 'UTC',
                                    })
                                }
                            />
                            <YAxis
                                allowDecimals={false}
                                width={32}
                                axisLine={false}
                                tickLine={false}
                            />
                            <ChartTooltip content={<ChartTooltipContent />} />
                            <Bar
                                dataKey="nightsBooked"
                                fill="var(--color-nightsBooked)"
                                radius={[4, 4, 0, 0]}
                                maxBarSize={44}
                            />
                        </BarChart>
                    </ChartContainer>
                </section>
            )}
            <section className="min-w-0 border-t pt-5">
                <header className="mb-4">
                    <h2 className="font-heading text-lg font-semibold">
                        Monthly breakdown
                    </h2>
                </header>

                {mobile ? (
                    months.map((row) => (
                        <MonthDisclosure
                            key={row.month}
                            month={
                                <>
                                    {monthFormat.format(
                                        new Date(row.month + '-01T00:00:00Z'),
                                    )}
                                    {row.month > currentMonth && (
                                        <small className="block text-muted-foreground">
                                            {bookedSoFarLabel}
                                        </small>
                                    )}
                                </>
                            }
                            headline={`${row.nightsBooked} ${row.nightsBooked === 1 ? 'night' : 'nights'} booked`}
                            fields={[
                                ['Nights owned', row.nightsOwned],
                                ['Nights blocked', row.nightsBlocked],
                                [
                                    'Occupancy',
                                    row.occupancyPercent === null
                                        ? '—'
                                        : row.occupancyPercent + '%',
                                ],
                                ...(showAmounts
                                    ? [
                                          [
                                              'Room revenue',
                                              row.amount ? (
                                                  <MoneyText
                                                      amount={row.amount}
                                                      currency={currency}
                                                  />
                                              ) : (
                                                  '—'
                                              ),
                                          ] as [string, React.ReactNode],
                                      ]
                                    : []),
                            ]}
                        />
                    ))
                ) : (
                    <Table
                        aria-label={`Monthly summary for ${year}`}
                        className="tabular-nums"
                    >
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">Month</TableHead>
                                <TableHead scope="col" className="text-right">
                                    Nights owned
                                </TableHead>
                                <TableHead scope="col" className="text-right">
                                    Nights blocked
                                </TableHead>
                                <TableHead scope="col" className="text-right">
                                    Nights booked
                                </TableHead>
                                <TableHead scope="col" className="text-right">
                                    Occupancy
                                </TableHead>
                                {showAmounts && (
                                    <TableHead
                                        scope="col"
                                        className="text-right"
                                    >
                                        Room revenue{' '}
                                        {currency ? `(${currency.code})` : ''}
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {months.map((row) => (
                                <TableRow key={row.month}>
                                    <TableHead
                                        scope="row"
                                        className="h-auto py-2"
                                    >
                                        <div className="flex flex-wrap items-center gap-2">
                                            <time dateTime={row.month}>
                                                {monthFormat.format(
                                                    new Date(
                                                        `${row.month}-01T00:00:00Z`,
                                                    ),
                                                )}
                                            </time>
                                            {row.month > currentMonth && (
                                                <Badge variant="secondary">
                                                    {bookedSoFarLabel}
                                                </Badge>
                                            )}
                                        </div>
                                    </TableHead>
                                    <TableCell className="text-right">
                                        {row.nightsOwned}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {row.nightsBlocked}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {row.nightsBooked}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {row.occupancyPercent === null
                                            ? '—'
                                            : `${row.occupancyPercent}%`}
                                    </TableCell>
                                    {showAmounts && (
                                        <TableCell className="text-right">
                                            {row.amount ? (
                                                <MoneyText
                                                    amount={row.amount}
                                                    currency={currency}
                                                    plain
                                                />
                                            ) : (
                                                '—'
                                            )}
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </section>

            {revenueNote && (
                <p className="text-sm text-muted-foreground">{revenueNote}</p>
            )}
        </div>
    );
}

OwnerSummary.layout = (props: { propertyCode: string }) => ({
    breadcrumbs: [
        { title: 'Summary', href: summary({ property: props.propertyCode }) },
    ],
});
