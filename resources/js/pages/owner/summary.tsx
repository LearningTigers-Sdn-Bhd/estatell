import { Head, router } from '@inertiajs/react';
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
    return (
        <div className="flex flex-1 flex-col gap-4 p-4">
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

            <div className="rounded-lg border">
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
                                <TableHead scope="col" className="text-right">
                                    Room revenue{' '}
                                    {currency ? `(${currency.code})` : ''}
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {months.map((row) => (
                            <TableRow key={row.month}>
                                <TableHead scope="row" className="h-auto py-2">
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
            </div>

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
