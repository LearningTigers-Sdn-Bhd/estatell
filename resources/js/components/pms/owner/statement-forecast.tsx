import { MoneyText } from '@/components/pms/money-text';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

export function StatementForecast({
    months,
    currency,
}: {
    months: App.Data.OwnerStatements.OwnerForecastMonthData[];
    currency: App.Data.Property.CurrencyData | null;
}) {
    const currencyLabel = currency ? ` (${currency.code})` : '';

    return (
        <section
            className="flex flex-col gap-3"
            aria-labelledby="statement-forecast"
        >
            <div className="flex flex-col gap-1">
                <h2
                    id="statement-forecast"
                    className="font-heading text-base font-semibold"
                >
                    Next 12 months
                </h2>
                <p className="text-sm text-muted-foreground">
                    Based on bookings so far. Not a promise.
                </p>
            </div>
            <div className="rounded-lg border">
                <Table
                    aria-labelledby="statement-forecast"
                    className="tabular-nums"
                >
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col">Month</TableHead>
                            <TableHead
                                scope="col"
                                className="text-right whitespace-normal"
                            >
                                Nights booked
                            </TableHead>
                            <TableHead
                                scope="col"
                                className="text-right whitespace-normal"
                            >
                                Expected revenue{currencyLabel}
                            </TableHead>
                            <TableHead
                                scope="col"
                                className="text-right whitespace-normal"
                            >
                                Costs{currencyLabel}
                            </TableHead>
                            <TableHead
                                scope="col"
                                className="text-right font-semibold whitespace-normal"
                            >
                                Your expected amount{currencyLabel}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {months.map((month) => (
                            <TableRow key={month.month}>
                                <TableHead
                                    scope="row"
                                    className="h-auto py-2 whitespace-normal"
                                >
                                    <time dateTime={month.month}>
                                        {month.label}
                                    </time>
                                </TableHead>
                                <TableCell className="text-right">
                                    {month.nights}
                                </TableCell>
                                <TableCell className="text-right">
                                    <MoneyText
                                        amount={month.revenue}
                                        currency={currency}
                                        plain
                                    />
                                </TableCell>
                                <TableCell className="text-right">
                                    <MoneyText
                                        amount={month.costs}
                                        currency={currency}
                                        plain
                                    />
                                </TableCell>
                                <TableCell className="text-right font-semibold">
                                    <MoneyText
                                        amount={month.ownerAmount}
                                        currency={currency}
                                        plain
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </section>
    );
}
